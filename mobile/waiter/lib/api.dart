import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

import 'models.dart';

/// A problem the screen can show: [reason] is a key from strings.dart or the server's reason.
class ApiError implements Exception {
  ApiError(this.reason, {this.status = 0, this.message, this.body});
  final String reason;
  final int status;
  final String? message;
  final Map<String, dynamic>? body;
  @override
  String toString() => 'ApiError($reason, $status, $message)';
}

/// The server's /api/v1 with a Sanctum token.
class Api {
  Api(String baseUrl, {this.token, http.Client? client})
      : baseUrl = normalise(baseUrl),
        _client = client ?? http.Client();

  final String baseUrl;
  String? token;
  final http.Client _client;

  /// "pos.example.com/" becomes "https://pos.example.com"; "pos.lan" and IPs stay on http.
  static String normalise(String url) {
    var u = url.trim();
    while (u.endsWith('/')) {
      u = u.substring(0, u.length - 1);
    }
    if (!u.startsWith('http://') && !u.startsWith('https://')) {
      final local = u.endsWith('.lan') || u.startsWith('localhost') || RegExp(r'^\d+\.\d+\.\d+\.\d+').hasMatch(u);
      u = '${local ? 'http' : 'https'}://$u';
    }
    return u;
  }

  Uri _uri(String path) => Uri.parse('$baseUrl/api/v1/$path');

  Map<String, String> get _headers => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Future<Map<String, dynamic>> _send(String method, String path, [Map<String, dynamic>? body]) async {
    http.Response res;
    try {
      final req = http.Request(method, _uri(path))..headers.addAll(_headers);
      if (body != null) req.body = jsonEncode(body);
      res = await http.Response.fromStream(await _client.send(req).timeout(const Duration(seconds: 20)));
    } on TimeoutException {
      throw ApiError('no_server');
    } catch (_) {
      throw ApiError('no_server');
    }
    Map<String, dynamic> data = {};
    try {
      final decoded = jsonDecode(utf8.decode(res.bodyBytes));
      if (decoded is Map<String, dynamic>) data = decoded;
    } catch (_) {}
    if (res.statusCode >= 200 && res.statusCode < 300) return data;
    final reason = switch (res.statusCode) {
      401 => 'unauthenticated',
      402 => 'subscription',
      403 => '${data['reason'] ?? 'no_permission'}',
      422 => 'login_failed',
      409 => '${data['reason'] ?? 'conflict'}',
      _ => 'no_server',
    };
    throw ApiError(reason, status: res.statusCode, message: data['message'] as String?, body: data);
  }

  Future<({String token, String name})> login(String email, String password, String device) async {
    final data = await _send('POST', 'auth/token', {'email': email, 'password': password, 'device_name': device});
    token = '${data['token']}';
    return (token: token!, name: '${data['user']?['name'] ?? ''}');
  }

  Future<void> logout() async {
    try {
      await _send('DELETE', 'auth/token');
    } catch (_) {}
    token = null;
  }

  Future<WaiterData> waiter([int? configId]) async =>
      WaiterData.fromJson(await _send('GET', 'pos/restaurant/waiter${configId != null ? '?config=$configId' : ''}'));

  Future<List<OpenBill>> floor(int configId) async {
    final data = await _send('GET', 'pos/restaurant/floor/$configId');
    return [for (final t in (data['tickets'] as List? ?? [])) OpenBill.fromJson(t)];
  }

  Future<Ticket> ticket(String uuid) async => Ticket.fromJson((await _send('GET', 'pos/restaurant/tickets/$uuid'))['ticket']);

  /// Saves the bill (and sends what is new to the kitchen). Returns the server's copy.
  Future<Ticket> save(Ticket t, {required bool send}) async =>
      Ticket.fromJson((await _send('PUT', 'pos/restaurant/tickets/${t.uuid}', t.payload(send: send)))['ticket']);

  /// The screens this user can open in the app; null from a server older than the app hub.
  Future<List<AppScreen>?> screens() async {
    try {
      final data = await _send('GET', 'app/screens');
      return [for (final s in (data['screens'] as List? ?? [])) AppScreen('${s['key']}', native: s['native'] == true)];
    } on ApiError catch (e) {
      if (e.status == 404) return null;
      rethrow;
    }
  }

  /// A short-lived link that opens [screen] in the web view, signed in as this user.
  Future<String> screenLink(String screen) async {
    final data = await _send('POST', 'app/link', {'screen': screen});
    return '$baseUrl${data['path']}';
  }
}

/// A screen of the system the app can open (see AppScreenController on the server).
class AppScreen {
  const AppScreen(this.key, {this.native = false});
  final String key;

  /// Drawn by the app itself (the waiter's tables); the others open in a web view.
  final bool native;
}
