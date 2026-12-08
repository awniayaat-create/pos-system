import 'dart:io' show Platform;

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'sound.dart';
import 'strings.dart';

/// The signed-in server and token, kept on the phone.
class Session {
  Session._(this._prefs);

  static Future<Session> load() async {
    final s = Session._(await SharedPreferences.getInstance());
    appLanguage.value = s._prefs.getString('language') ?? 'ar';
    final server = s.server, token = s._prefs.getString('token');
    if (server != null && token != null) s.api = Api(server, token: token);
    await sounds.load(s._prefs);
    return s;
  }

  final SharedPreferences _prefs;
  Api? api;

  String? get server => _prefs.getString('server');
  String? get email => _prefs.getString('email');
  int? get configId => _prefs.getInt('config');
  set configId(int? id) => id == null ? _prefs.remove('config') : _prefs.setInt('config', id);

  /// The floor plan as a grid of tiles ("2d") or the 3D hall ("3d", the default).
  String get floorView => _prefs.getString('floor_view') ?? '3d';
  set floorView(String v) => _prefs.setString('floor_view', v);

  /// The screen opened by itself when the app starts (for example the cashier on a shop PC).
  String? get startScreen => _prefs.getString('start_screen');
  set startScreen(String? key) => key == null ? _prefs.remove('start_screen') : _prefs.setString('start_screen', key);

  /// Guided tours are shown once per phone.
  bool tourSeen(String key) => _prefs.getBool('tour.$key') ?? false;
  Future<void> markTourSeen(String key) => _prefs.setBool('tour.$key', true);

  Future<void> signIn(String server, String email, String password) async {
    final api = Api(server);
    final me = await api.login(email, password, 'Nuqta app ($platformName)');
    await _prefs.setString('server', api.baseUrl);
    await _prefs.setString('email', email);
    await _prefs.setString('token', me.token);
    this.api = api;
  }

  Future<void> signOut() async {
    await api?.logout();
    api = null;
    await _prefs.remove('token');
  }

  Future<void> setLanguage(String lang) async {
    appLanguage.value = lang;
    await _prefs.setString('language', lang);
  }
}

/// The device kind, in the token's name (shown to the owner with the signed-in devices).
String get platformName {
  if (kIsWeb) return 'web';
  if (Platform.isWindows) return 'Windows';
  if (Platform.isIOS) return 'iPhone';
  if (Platform.isAndroid) return 'Android';
  return Platform.operatingSystem;
}
