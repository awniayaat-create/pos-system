import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

typedef Json = Map<String, dynamic>;

/// A problem a screen can show. [reason] is the server's, or "offline".
class ApiError implements Exception {
  ApiError(this.message, {this.reason = '', this.status = 0, this.body = const {}});
  final String message;
  final String reason;
  final int status;
  final Json body;
  bool get offline => reason == 'offline';
  @override
  String toString() => message;
}

/// A file sent with a form, such as a photo.
typedef Upload = ({String field, String name, List<int> bytes});

/// How requests leave the app: over HTTP, or answered inside the app by the demo.
abstract class Transport {
  Future<({int status, Json body})> send(String method, String path, {Json? body, String? token, Upload? file});
}

class HttpTransport implements Transport {
  HttpTransport(String server, {http.Client? client}) : base = '${server.replaceFirst(RegExp(r'/+$'), '')}/api/v1', _client = client ?? http.Client();
  final String base;
  final http.Client _client;

  @override
  Future<({int status, Json body})> send(String method, String path, {Json? body, String? token, Upload? file}) async {
    final headers = {'Accept': 'application/json', 'Authorization': ?(token == null ? null : 'Bearer $token')};
    if (file != null) {
      final form = http.MultipartRequest(method, Uri.parse('$base/$path'))
        ..headers.addAll(headers)
        ..fields.addAll({for (final e in (body ?? const {}).entries) if (e.value != null) e.key: '${e.value}'})
        ..files.add(http.MultipartFile.fromBytes(file.field, file.bytes, filename: file.name));
      return _read(await http.Response.fromStream(await _client.send(form).timeout(const Duration(seconds: 60))));
    }
    final request = http.Request(method, Uri.parse('$base/$path'))
      ..headers.addAll({...headers, 'Content-Type': 'application/json'});
    if (body != null) request.body = jsonEncode(body);
    return _read(await http.Response.fromStream(await _client.send(request).timeout(const Duration(seconds: 20))));
  }

  static ({int status, Json body}) _read(http.Response response) {
    Object? decoded;
    try {
      decoded = jsonDecode(utf8.decode(response.bodyBytes));
    } on FormatException {
      decoded = null; // an error page
    }
    return (status: response.statusCode, body: decoded is Json ? decoded : <String, dynamic>{});
  }
}

class Api {
  Api(this.transport, {this.token});
  final Transport transport;
  String? token;

  /// Called when the server no longer knows the token.
  void Function()? onSignedOut;

  Future<Json> get(String path, [Map<String, Object?> query = const {}]) {
    final q = {for (final e in query.entries) if (e.value != null) e.key: '${e.value}'};
    return call('GET', q.isEmpty ? path : '$path?${Uri(queryParameters: q).query}');
  }

  Future<Json> post(String path, [Json body = const {}, Upload? file]) => call('POST', path, body, file);

  Future<Json> call(String method, String path, [Json? body, Upload? file]) async {
    final sent = token;
    final ({int status, Json body}) answer;
    try {
      answer = await transport.send(method, path, body: body, token: sent, file: file);
    } on ApiError {
      rethrow;
    } catch (_) {
      throw ApiError('ماكو اتصال بالإنترنت. تأكد من الشبكة وحاول مرة ثانية.', reason: 'offline');
    }
    if (answer.status >= 200 && answer.status < 300) return answer.body;
    if (answer.status == 401 && sent != null && sent == token) onSignedOut?.call();
    final errors = answer.body['errors'];
    final first = errors is Map && errors.isNotEmpty ? (errors.values.first as List).first : null;
    throw ApiError(
      '${first ?? (answer.status < 500 || answer.status == 503 ? answer.body['message'] : null) ?? 'صار خلل بالخادم. حاول بعد شوية.'}',
      reason: '${answer.body['reason'] ?? (errors is Map && errors.isNotEmpty ? errors.keys.first : '')}',
      status: answer.status,
      body: answer.body,
    );
  }
}
