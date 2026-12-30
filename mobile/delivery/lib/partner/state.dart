import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../core/api.dart';
import '../core/config.dart';
import '../core/bell.dart';
import '../core/format.dart';
import '../core/models.dart';

/// The partners' app: a driver's trips, or a restaurant's orders. One person, one of the two.
class Work extends ChangeNotifier with WidgetsBindingObserver {
  Work(this.api, this.prefs, {Bell? bell}) : bell = bell ?? Bell() {
    api
      ..token = prefs.getString('staff_token')
      ..onSignedOut = _forget;
    role = prefs.getString('role');
    name = prefs.getString('name') ?? '';
    theme = ThemeMode.values.asNameMap()[prefs.getString('theme')] ?? ThemeMode.system;
    WidgetsBinding.instance.addObserver(this);
    if (signedIn) start();
  }

  final Api api;
  final SharedPreferences prefs;
  final Bell bell;
  late ThemeMode theme;
  String? role;
  String name = '';
  bool get signedIn => api.token != null && role != null;
  bool get isDriver => role == 'driver';

  /// The first answer is here.
  bool loaded = false;
  ApiError? problem;
  Timer? _timer;
  int _asked = 0;

  void setTheme(ThemeMode mode) {
    theme = mode;
    prefs.setString('theme', mode.name);
    notifyListeners();
  }

  Future<void> signIn(String email, String password) async {
    // Staff have an email; sellers and drivers from the app sign in with their number.
    final answer = email.contains('@') ? await api.post('auth/token', {'email': email, 'password': password, 'device_name': partnerName}) : await api.post('partner/auth/login', {'phone': latinDigits(email), 'password': password, 'device_name': partnerName});
    await _enter(answer);
  }

  /// The first time: the code from the management, and a password of their own.
  Future<void> activate(String phone, String code, String password) async => _enter(await api.post('partner/auth/activate', {'phone': latinDigits(phone), 'code': latinDigits(code), 'password': password, 'device_name': partnerName}));

  Future<void> _enter(Json answer) async {
    api.token = '${answer['token']}';
    try {
      final me = await api.get('me');
      role = '${me['role']}';
      name = '${me['name']}';
      // Refuse here, in words, someone whose account is neither.
      await api.get(isDriver ? 'driver/home' : 'partner');
    } on ApiError catch (e) {
      api.token = null;
      role = null;
      throw e.status == 403 ? ApiError('هذا الحساب مو مربوط بمطعم ولا بسايق. خلي مدير النظام يربطه.') : e;
    }
    await prefs.setString('staff_token', api.token!);
    await prefs.setString('role', role!);
    await prefs.setString('name', name);
    start();
    notifyListeners();
  }

  Future<void> signOut() async {
    try {
      if (isDriver && online) await api.post('driver/online', {'online': false});
      await api.call('DELETE', 'auth/token');
    } on ApiError {
      // The phone forgets either way.
    }
    _forget();
  }

  void _forget() {
    _timer?.cancel();
    _gps?.cancel();
    _gps = _here = null;
    api.token = null;
    role = null;
    loaded = online = false;
    orders = [];
    runs = [];
    pool = [];
    stores = [];
    _known = null;
    for (final k in ['staff_token', 'role', 'name']) {
      prefs.remove(k);
    }
    notifyListeners();
  }

  void start() {
    refresh();
    _timer?.cancel();
    _timer = Timer.periodic(const Duration(seconds: 8), (_) => refresh());
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && signedIn) start();
  }

  Future<void> refresh() async {
    if (!signedIn) return;
    final ask = ++_asked;
    try {
      final answer = await api.get(isDriver ? 'driver/home' : 'partner');
      if (ask != _asked || !signedIn) return; // something newer was asked meanwhile
      _take(answer);
    } on ApiError catch (e) {
      if (ask != _asked) return;
      problem = e;
      notifyListeners();
    }
  }

  /// Everything the server answers a tap with is the new state.
  Future<void> _do(String path, [Json body = const {}]) async {
    _asked++;
    try {
      final answer = await api.post(path, body);
      _asked++;
      _take(answer);
    } on ApiError catch (e) {
      if (e.body.containsKey('pool')) _take(e.body);
      rethrow;
    }
  }

  void _take(Json j) {
    problem = null;
    loaded = true;
    if (j.containsKey('stats')) stats = (j['stats'] as Json).map((k, v) => MapEntry(k, (v as num).round()));
    if (isDriver) {
      if (j['driver'] case final Json d) {
        name = '${d['name']}';
        online = d['is_online'] == true;
      } else if (j.containsKey('driver')) {
        problem = ApiError('حسابك بعده ما مربوط بسايق. خلي مدير النظام يربطه من شاشة السواق.');
      }
      if (j.containsKey('runs')) runs = [for (final r in j['runs'] as List) Run(r as Json)];
      if (j.containsKey('pool')) pool = [for (final r in j['pool'] as List) Run(r as Json)];
      _ringFor({for (final r in pool) r.uuid, for (final r in runs) if (r.deliveredAt == null) r.uuid});
      _follow();
    } else {
      if (j.containsKey('stores')) stores = [for (final s in j['stores'] as List) Store(s as Json)];
      if (j.containsKey('orders')) orders = [for (final o in j['orders'] as List) Order(o as Json)];
      _ringFor({for (final o in orders) if (o.stage == Stage.placed) o.uuid});
      // A new order keeps ringing until someone takes it.
      if (orders.any((o) => o.stage == Stage.placed)) _insist();
    }
    notifyListeners();
  }

  Set<String>? _known;
  DateTime _rang = DateTime(2000);
  void _ringFor(Set<String> ids) {
    final fresh = ids.difference(_known ?? (isDriver ? ids : {}));
    _known = ids;
    if (fresh.isNotEmpty) _ring();
  }

  void _ring() {
    _rang = DateTime.now();
    bell.ring();
  }

  void _insist() {
    if (DateTime.now().difference(_rang) > const Duration(seconds: 14)) _ring();
  }

  Map<String, int> stats = {};

  // ---- The driver
  bool online = false;
  List<Run> runs = [], pool = [];
  List<Run> get open => [for (final r in runs) if (r.deliveredAt == null) r];
  List<Run> get done => [for (final r in runs) if (r.deliveredAt != null) r];
  StreamSubscription<Position>? _gps;

  /// The phone does not say where it is.
  bool noPlace = false;
  bool _settingUp = false;

  Future<void> setOnline(bool on) => _do('driver/online', {'online': on});
  Future<void> take(Run r) => _do('driver/pool/${r.uuid}/take');
  Future<void> delivered(Run r) async {
    await _do('driver/runs/${r.uuid}/delivered');
    unawaited(refresh()); // the day's cash and count
  }

  Position? _here;
  DateTime _said = DateTime(2000);
  void _sayPlace() {
    _said = DateTime.now();
    api.post('driver/location', {'lat': _here!.latitude, 'lng': _here!.longitude}).then((_) {}, onError: (_) {});
  }

  /// Customers follow the driver only while working, or with an order in hand.
  Future<void> _follow() async {
    final wanted = online || open.isNotEmpty;
    if (!wanted) {
      await _gps?.cancel();
      _gps = _here = null;
      return;
    }
    // The phone is silent while it stands still; the server forgets an old place.
    if (_here != null && DateTime.now().difference(_said) > const Duration(minutes: 2)) _sayPlace();
    if (_gps != null || _settingUp) return;
    _settingUp = true;
    try {
      var allowed = await Geolocator.checkPermission();
      if (allowed == LocationPermission.denied && !noPlace) allowed = await Geolocator.requestPermission();
      final blind = allowed == LocationPermission.denied || allowed == LocationPermission.deniedForever || !await Geolocator.isLocationServiceEnabled();
      if (blind != noPlace) {
        noPlace = blind;
        notifyListeners();
      }
      if (blind) return;
      const every = 20;
      final settings = switch (defaultTargetPlatform) {
        // Keeps going with the screen off, and says so in a notification.
        TargetPlatform.android => AndroidSettings(accuracy: LocationAccuracy.high, distanceFilter: every, intervalDuration: const Duration(seconds: 6), foregroundNotificationConfig: const ForegroundNotificationConfig(notificationTitle: partnerName, notificationText: 'الزبون يتابع طلبه على الخريطة وأنت بالدوام', enableWakeLock: true, setOngoing: true)),
        TargetPlatform.iOS => AppleSettings(accuracy: LocationAccuracy.high, distanceFilter: every, activityType: ActivityType.automotiveNavigation, allowBackgroundLocationUpdates: true, showBackgroundLocationIndicator: true),
        _ => const LocationSettings(distanceFilter: every),
      };
      _gps = Geolocator.getPositionStream(locationSettings: settings).listen(
        (p) {
          _here = p;
          _sayPlace();
        },
        onError: (_) {
          _gps?.cancel();
          _gps = null;
        },
      );
    } catch (_) {
      noPlace = true;
    } finally {
      _settingUp = false;
    }
  }

  // ---- The restaurant
  List<Store> stores = [];
  List<Order> orders = [];
  Future<void> move(Order o, String action, [Json body = const {}]) => _do('partner/orders/${o.uuid}/$action', body);
  Future<void> pause(Store s, int minutes) => _do('partner/stores/${s.id}/pause', {'minutes': minutes});
  Future<List<MenuSection>> menu(int store) async => [for (final s in (await api.get('partner/stores/$store/menu'))['sections'] as List) MenuSection(s as Json)];
  /// An outside seller's own store (partner/stores/{id}/…): everything answers with the whole of it.
  Future<Json> seller(int store, String path, [Json body = const {}, Upload? file]) => api.post('partner/stores/$store/$path', body, file);
  Future<Json> sellerGet(int store, String path, [Map<String, Object?> query = const {}]) => api.get('partner/stores/$store/$path', query);
  Future<Json> sellerDelete(int store, String path) => api.call('DELETE', 'partner/stores/$store/$path');
  Future<void> setAvailable(int store, int product, bool on) => api.post('partner/stores/$store/products/$product/availability', {'available': on});

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    _gps?.cancel();
    bell.dispose();
    super.dispose();
  }
}

class WorkScope extends InheritedNotifier<Work> {
  const WorkScope({super.key, required Work work, required super.child}) : super(notifier: work);
}

extension WorkOf on BuildContext {
  Work get work => dependOnInheritedWidgetOfExactType<WorkScope>()!.notifier!;
  Work get readWork => getInheritedWidgetOfExactType<WorkScope>()!.notifier!;
}

/// Runs a tap, and says what went wrong in place.
Future<bool> attempt(BuildContext context, Future<void> Function() act, void Function(BuildContext, String) say) async {
  try {
    await act();
    return true;
  } on ApiError catch (e) {
    if (context.mounted) say(context, e.message);
    return false;
  }
}
