import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'strings.dart';

/// The signed-in server and token, kept on the phone.
class Session {
  Session._(this._prefs);

  static Future<Session> load() async {
    final s = Session._(await SharedPreferences.getInstance());
    appLanguage.value = s._prefs.getString('language') ?? 'ar';
    final server = s.server, token = s._prefs.getString('token');
    if (server != null && token != null) s.api = Api(server, token: token);
    return s;
  }

  final SharedPreferences _prefs;
  Api? api;

  String? get server => _prefs.getString('server');
  String? get email => _prefs.getString('email');
  int? get configId => _prefs.getInt('config');
  set configId(int? id) => id == null ? _prefs.remove('config') : _prefs.setInt('config', id);

  Future<void> signIn(String server, String email, String password) async {
    final api = Api(server);
    final me = await api.login(email, password, 'Waiter app');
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
