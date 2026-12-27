import 'dart:convert';
import 'dart:io';

import 'models.dart';

class AppAiHttpResponse {
  const AppAiHttpResponse({required this.statusCode, required this.body});

  final int statusCode;
  final String body;
}

typedef AppAiHttpPostHandler = Future<AppAiHttpResponse> Function(
  Uri url,
  Map<String, String> headers,
  String body,
);

/// Calls `POST <business.tool_url>` using the session's short-lived `tool_token`.
/// Never uses HMAC secrets on device and never leaks `tool_token` in errors.
class AppAiBusinessToolClient {
  AppAiBusinessToolClient({
    AppAiHttpPostHandler? postHandler,
    this.timeout = const Duration(seconds: 15),
  }) : _postHandler = postHandler;

  final AppAiHttpPostHandler? _postHandler;
  final Duration timeout;

  Future<Map<String, dynamic>> execute(
    AppAiBusinessSession business,
    AppAiToolCall call,
  ) async {
    final uri = Uri.tryParse(business.toolUrl);
    if (uri == null ||
        uri.scheme != 'https' ||
        business.toolToken.isEmpty) {
      return const {'ok': false, 'error': 'invalid_business_session'};
    }

    final payload = jsonEncode({
      'id': call.id,
      'name': call.name,
      'args': call.args,
    });

    final headers = <String, String>{
      'Authorization': 'Bearer ${business.toolToken}',
      'Content-Type': 'application/json',
      'Accept': 'application/json',
    };

    try {
      final res = _postHandler != null
          ? await _postHandler(uri, headers, payload)
          : await _defaultPost(uri, headers, payload);

      if (res.statusCode == 200) {
        final decoded = jsonDecode(res.body);
        if (decoded is Map<String, dynamic>) {
          final resp = decoded['response'];
          if (resp is Map<String, dynamic>) return resp;
          if (resp is Map) return Map<String, dynamic>.from(resp);
          return {'ok': decoded['ok'] == true};
        }
        return const {'ok': false, 'error': 'invalid_response'};
      }

      if (res.statusCode == 401) {
        return const {'ok': false, 'error': 'unauthorized'};
      }
      if (res.statusCode == 403) {
        return const {'ok': false, 'error': 'forbidden'};
      }
      if (res.statusCode == 429) {
        return const {'ok': false, 'error': 'rate_limited'};
      }

      return {'ok': false, 'error': 'http_${res.statusCode}'};
    } catch (_) {
      // Do not echo raw exception text that might contain token or URL query.
      return const {'ok': false, 'error': 'tool_request_failed'};
    }
  }

  Future<AppAiHttpResponse> _defaultPost(
    Uri uri,
    Map<String, String> headers,
    String body,
  ) async {
    final httpClient = HttpClient()..connectionTimeout = timeout;
    try {
      final req = await httpClient.postUrl(uri).timeout(timeout);
      req.followRedirects = false;
      headers.forEach(req.headers.set);
      req.add(utf8.encode(body));
      final resp = await req.close().timeout(timeout);
      final text = await resp.transform(utf8.decoder).join().timeout(timeout);
      return AppAiHttpResponse(statusCode: resp.statusCode, body: text);
    } finally {
      httpClient.close(force: true);
    }
  }
}
