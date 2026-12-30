import 'dart:async';
import 'dart:convert';
import 'dart:math' as math;

import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/models.dart';

/// Everything the customer's app remembers: who, where to, the cart, and the home page.
class Shop extends ChangeNotifier {
  Shop(this.api, this.prefs) {
    api
      ..token = prefs.getString('token')
      ..onSignedOut = _forget;
    theme = ThemeMode.values.asNameMap()[prefs.getString('theme')] ?? ThemeMode.system;
    welcomed = prefs.getBool('welcomed') ?? false;
    final spot = prefs.getString('spot');
    if (spot != null) guestSpot = Address(jsonDecode(spot) as Json);
    final cart = prefs.getString('cart');
    if (cart != null) {
      try {
        final j = jsonDecode(cart) as Json;
        cartStore = Store(j['store'] as Json);
        lines = [for (final l in j['lines'] as List) CartLine.fromJson(l as Json)];
        code = '${j['code'] ?? ''}';
      } catch (_) {
        prefs.remove('cart'); // from an older version of the app
      }
    }
  }

  final Api api;
  final SharedPreferences prefs;

  // ---- Looks
  late ThemeMode theme;
  late bool welcomed;
  void setTheme(ThemeMode mode) {
    theme = mode;
    prefs.setString('theme', mode.name);
    notifyListeners();
  }

  void setWelcomed() {
    welcomed = true;
    prefs.setBool('welcomed', true);
    notifyListeners();
  }

  // ---- Who
  bool get signedIn => api.token != null;
  String name = '', phone = '';
  List<Address> addresses = [];
  Set<int> favorites = {};

  /// Delivery codes of their own: won on the wheel, or bought with points.
  List<Json> codes = [];
  void _setCodes(Object? rows) => codes = [for (final c in (rows as List?) ?? const []) c as Json];

  Future<void> loadMe() async {
    if (!signedIn) return;
    final me = await api.get('market/me');
    _setAccount(me['account'] as Json);
    favorites = {for (final f in me['favorites'] as List) f as int};
    _setCodes(me['codes']);
    unread = me['unread'] as int? ?? 0;
    _setAddresses(me['addresses']);
  }

  void _setAccount(Json a) {
    name = '${a['name']}';
    phone = '${a['phone']}';
  }

  /// [how] is "login", "register" or "reset".
  Future<void> signIn(String how, Json body) async {
    final answer = await api.post('market/auth/$how', {...body, 'device': 'app'});
    api.token = answer['token'] as String;
    await prefs.setString('token', api.token!);
    _setAccount(answer['account'] as Json);
    notifyListeners();
    try {
      await loadMe();
      // The place picked before signing in becomes the first address.
      final spot = guestSpot;
      if (addresses.isEmpty && spot != null && spot.details.isNotEmpty) {
        await saveAddress(null, {'label': spot.label, 'area': spot.area, 'details': spot.details, 'lat': spot.at?.latitude, 'lng': spot.at?.longitude});
      }
    } on ApiError {
      // Signed in all the same; the pages load these again.
    }
  }

  Future<void> rename(String value) async {
    _setAccount((await api.call('PUT', 'market/me', {'name': value}))['account'] as Json);
    notifyListeners();
  }

  Future<void> signOut() async {
    try {
      await api.post('market/logout');
    } on ApiError {
      // The phone forgets the account either way.
    }
    _forget();
  }

  Future<void> deleteAccount(String password) async {
    await api.call('DELETE', 'market/me', {'password': password});
    _forget();
  }

  void _forget() {
    api.token = null;
    prefs.remove('token');
    name = phone = '';
    addresses = [];
    favorites = {};
    codes = [];
    orders = null;
    unread = 0;
    _addressId = null;
    notifyListeners();
  }

  Future<void> toggleFavorite(int store) async {
    final on = !favorites.contains(store);
    on ? favorites.add(store) : favorites.remove(store);
    notifyListeners();
    try {
      await api.post('market/stores/$store/favorite', {'on': on});
    } on ApiError {
      on ? favorites.remove(store) : favorites.add(store);
      notifyListeners();
      rethrow;
    }
  }

  // ---- Where to
  int? _addressId;
  Address? guestSpot;
  Address? get address => addresses.where((a) => a.id == _addressId).firstOrNull ?? addresses.where((a) => a.isDefault).firstOrNull ?? addresses.firstOrNull ?? guestSpot;

  void _setAddresses(Object? rows) {
    addresses = [for (final a in rows as List) Address(a as Json)];
    notifyListeners();
  }

  Future<void> pickAddress(Address a) async {
    _addressId = a.id;
    notifyListeners();
    unawaited(loadHome());
    try {
      if (!a.isDefault) _setAddresses((await api.post('market/addresses/${a.id}/default'))['addresses']);
    } on ApiError {
      // It is picked for now; next time the old default shows.
    }
  }

  Future<void> saveAddress(int? id, Json body) async {
    if (!signedIn) {
      final row = {...body, 'id': 0, 'full': [body['area'], body['details']].where((v) => v != null && v != '').join('، ')};
      await prefs.setString('spot', jsonEncode(row));
      guestSpot = Address(row);
      notifyListeners();
    } else {
      final answer = id == null ? await api.post('market/addresses', body) : await api.call('PUT', 'market/addresses/$id', body);
      _addressId = answer['id'] as int?;
      _setAddresses(answer['addresses']);
    }
    unawaited(loadHome());
  }

  Future<void> deleteAddress(int id) async => _setAddresses((await api.call('DELETE', 'market/addresses/$id'))['addresses']);

  // ---- The home page
  List<Store> stores = [];
  List<PromoBanner> banners = [];
  List<Item> popular = [];
  List<String> tags = [];
  bool loaded = false;
  ApiError? homeError;
  bool errands = true;

  /// The services the shop has switched on: jobs, join, wheel, points.
  Set<String> services = {};
  String mapTiles = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
  /// Where the sample photos are credited, while the shop shows them.
  String? photoCredits;
  String? supportPhone;
  LatLng center = const LatLng(35.4681, 44.3922);

  Json get _here => {'lat': address?.at?.latitude, 'lng': address?.at?.longitude};

  Future<void> loadHome() async {
    try {
      final h = await api.get('market/home', _here);
      stores = [for (final s in h['stores'] as List) Store(s as Json)];
      banners = [for (final b in h['banners'] as List) PromoBanner(b as Json)];
      popular = [for (final i in h['popular'] as List) Item(i as Json)];
      tags = [for (final t in h['tags'] as List) '$t'];
      final config = h['config'] as Json;
      moneyDecimals = config['decimals'] as int? ?? 0;
      errands = config['errands'] == true;
      services = {for (final e in ((config['services'] as Json?) ?? const {}).entries) if (e.value == true) e.key};
      mapTiles = '${config['map_tiles']}';
      supportPhone = config['support_phone'] as String?;
      photoCredits = config['photo_credits'] as String?;
      center = place((config['center'] as List)[0], (config['center'] as List)[1]) ?? center;
      loaded = true;
      homeError = null;
    } on ApiError catch (e) {
      homeError = e;
    }
    notifyListeners();
  }

  Future<(Store, List<MenuSection>)> menu(int store) async {
    final j = await api.get('market/stores/$store', _here);
    return (Store(j['store'] as Json), [for (final s in j['sections'] as List) MenuSection(s as Json)]);
  }

  Future<(List<Store>, List<Item>)> search(String q) async {
    final j = await api.get('market/search', {'q': q, ..._here});
    return ([for (final s in j['stores'] as List) Store(s as Json)], [for (final i in j['items'] as List) Item(i as Json)]);
  }

  List<String> get recentSearches => prefs.getStringList('searches') ?? const [];
  void rememberSearch(String q) {
    prefs.setStringList('searches', [q, ...recentSearches.where((s) => s != q)].take(8).toList());
  }

  void forgetSearches() => prefs.remove('searches');

  // ---- The cart
  Store? cartStore;
  List<CartLine> lines = [];
  String code = '';

  /// Same key for the same try, so a lost answer never orders twice.
  String? _key;

  int get pieces => lines.fold(0, (s, l) => s + l.quantity);
  int get subtotal => lines.fold(0, (s, l) => s + l.total);
  int countOf(int item) => lines.where((l) => l.itemId == item).fold(0, (s, l) => s + l.quantity);

  void add(Store store, CartLine line) {
    if (cartStore?.id != store.id) {
      lines = [];
      code = '';
    }
    cartStore = store;
    final same = lines.where((l) => l.sameAs(line)).firstOrNull;
    same == null ? lines.add(line) : same.quantity = math.min(50, same.quantity + line.quantity);
    _cartChanged();
  }

  void setQuantity(CartLine line, int quantity) {
    quantity <= 0 ? lines.remove(line) : line.quantity = quantity;
    if (lines.isEmpty) {
      cartStore = null;
      code = '';
    }
    _cartChanged();
  }

  /// The + and − of a plain item on the menu.
  void setItemQuantity(Store store, Item item, int quantity) {
    final line = cartStore?.id == store.id ? lines.where((l) => l.productId == item.id && l.optionIds.isEmpty && l.note.isEmpty).firstOrNull : null;
    line == null ? add(store, CartLine(productId: item.id, itemId: item.id, name: item.name, art: item.art, image: item.image, price: item.price, quantity: quantity)) : setQuantity(line, quantity);
  }

  void setCode(String value) {
    code = value;
    _cartChanged();
  }

  void clearCart() {
    lines = [];
    cartStore = null;
    code = '';
    _cartChanged();
  }

  void _cartChanged() {
    _key = null;
    cartStore == null ? prefs.remove('cart') : prefs.setString('cart', jsonEncode({'store': cartStore!.json, 'lines': lines, 'code': code}));
    notifyListeners();
  }

  Json _cart(bool pickup) => {'lines': [for (final l in lines) l.toRequest()], 'pickup': pickup, 'code': code.isEmpty ? null : code};

  Future<Quote> quote({bool pickup = false, DateTime? dueAt}) async => Quote((await api.post('market/stores/${cartStore!.id}/quote', {..._cart(pickup), ..._here, 'due_at': dueAt?.toUtc().toIso8601String()}))['quote'] as Json);

  static final _random = math.Random.secure();
  static String newKey() => List.generate(24, (_) => _random.nextInt(36).toRadixString(36)).join();

  Future<Order> placeOrder({required bool pickup, required int total, String note = '', DateTime? dueAt}) async {
    final body = {
      ..._cart(pickup),
      'key': _key ??= newKey(),
      'address_id': pickup ? null : address?.id,
      'note': note.isEmpty ? null : note,
      'due_at': dueAt?.toUtc().toIso8601String(),
      'total': total,
    };
    final order = Order((await api.post('market/stores/${cartStore!.id}/orders', body))['order'] as Json);
    final used = code.toUpperCase();
    codes = [for (final c in codes) if (c['code'] != used) c];
    clearCart();
    _keep(order);
    return order;
  }

  /// Puts an old order in the cart again, with what the menu still has. Returns how many lines were left out.
  Future<int> reorder(Order order) async {
    final (store, sections) = await menu(order.storeId!);
    var missing = 0;
    final fresh = <CartLine>[];
    for (final l in order.lines) {
      Item? item;
      Variant? size;
      for (final i in sections.expand((s) => s.items)) {
        final v = i.variants.where((v) => v.id == l.productId).firstOrNull;
        if (i.id == l.productId || v != null) (item, size) = (i, v);
      }
      if (item == null || !item.available || size?.available == false) {
        missing++;
        continue;
      }
      final groups = size?.groups ?? item.groups;
      final offered = {for (final g in groups) for (final o in g.options) o.id: o};
      final picked = [for (final o in l.options) ?offered[o.id]];
      if (picked.length != l.options.length || groups.any((g) => g.options.where((o) => picked.contains(o)).length < g.min)) {
        missing++;
        continue;
      }
      fresh.add(CartLine(
        productId: l.productId,
        itemId: item.id,
        name: item.name,
        art: item.art,
        image: item.image,
        price: (size?.price ?? item.price) + picked.fold(0, (s, o) => s + o.price),
        quantity: l.quantity,
        optionIds: [for (final o in picked) o.id],
        choices: [?size?.name, for (final o in picked) o.name].join('، '),
        note: l.note ?? '',
      ));
    }
    if (fresh.isNotEmpty) {
      clearCart();
      for (final l in fresh) {
        add(store, l);
      }
    }
    return missing;
  }

  // ---- Orders
  List<Order>? orders;
  Order? get activeOrder => orders?.where((o) => o.active).firstOrNull;

  Future<void> loadOrders() async {
    if (!signedIn) return;
    orders = [for (final o in (await api.get('market/orders'))['orders'] as List) Order(o as Json)];
    notifyListeners();
  }

  void _keep(Order order) {
    orders = [order, ...?orders?.where((o) => o.uuid != order.uuid)]..sort((a, b) => b.placedAt.compareTo(a.placedAt));
    notifyListeners();
  }

  Future<Order> order(String uuid) async {
    final o = Order((await api.get('market/orders/$uuid'))['order'] as Json);
    if (orders != null) _keep(o);
    return o;
  }

  Future<Order> cancel(String uuid, String reason) async {
    final order = _kept(await api.post('market/orders/$uuid/cancel', {'reason': reason}));
    unawaited(loadMe().catchError((_) {})); // its code comes back
    return order;
  }

  Future<Order> rate(String uuid, int stars, int? driver, String comment) async => _kept(await api.post('market/orders/$uuid/rate', {'stars': stars, 'driver_stars': driver, 'comment': comment.isEmpty ? null : comment}));
  Order _kept(Json answer) {
    final o = Order(answer['order'] as Json);
    _keep(o);
    return o;
  }

  Future<Order> sendErrand(Json body) async => _kept(await api.post('market/errands', body));

  /// Something is wrong with an order. The photo goes to the shop's management only.
  Future<Order> report(String uuid, String kind, String note, Upload? photo) async => _kept(await api.post('market/orders/$uuid/problem', {'kind': kind, 'note': note.isEmpty ? null : note}, photo));

  // ---- What the app has to tell
  int unread = 0;
  Future<List<Json>> notices() async => _noticed(await api.get('market/notices'));
  Future<List<Json>> readNotices(int upTo) async => _noticed(await api.post('market/notices/read', {'up_to': upTo}));
  List<Json> _noticed(Json answer) {
    unread = answer['unread'] as int? ?? 0;
    notifyListeners();
    return [for (final n in answer['notices'] as List) n as Json];
  }

  /// The newest one this phone has not shown yet, once.
  Future<Json?> freshNotice() async {
    if (!signedIn) return null;
    final list = await notices();
    if (list.isEmpty) return null;
    final newest = list.first['id'] as int, seen = prefs.getInt('noticed');
    if (seen == newest) return null;
    await prefs.setInt('noticed', newest);
    return list.first['read'] == true || (seen ?? 0) > newest ? null : list.first;
  }

  // ---- Weekly orders
  Future<List<Json>> repeats() async => _rows(await api.get('market/repeats'));
  Future<Json> repeatQuote(String uuid, int? address) => api.post('market/orders/$uuid/repeat/quote', {'address_id': address});
  Future<List<Json>> addRepeat(String uuid, Json body) async => _rows(await api.post('market/orders/$uuid/repeat', body));
  Future<List<Json>> changeRepeat(int id, Json body) async => _rows(await api.call('PUT', 'market/repeats/$id', body));
  Future<List<Json>> deleteRepeat(int id) async => _rows(await api.call('DELETE', 'market/repeats/$id'));
  static List<Json> _rows(Json answer) => [for (final r in answer['repeats'] as List) r as Json];

  // ---- Services
  Future<Json> spin() async => _withCodes(await api.post('market/wheel/spin'));
  Future<Json> points() async => _withCodes(await api.get('market/points'));
  Future<Json> redeem() async => _withCodes(await api.post('market/points/redeem'));
  Json _withCodes(Json answer) {
    _setCodes(answer['codes']);
    notifyListeners();
    return answer;
  }
}

class ShopScope extends InheritedNotifier<Shop> {
  const ShopScope({super.key, required Shop shop, required super.child}) : super(notifier: shop);
}

extension ShopOf on BuildContext {
  /// Rebuilds when anything in it changes.
  Shop get shop => dependOnInheritedWidgetOfExactType<ShopScope>()!.notifier!;

  /// For callbacks.
  Shop get readShop => getInheritedWidgetOfExactType<ShopScope>()!.notifier!;
}
