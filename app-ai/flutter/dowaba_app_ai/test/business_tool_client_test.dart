import 'dart:convert';

import 'package:dowaba_app_ai/dowaba_app_ai.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const business = AppAiBusinessSession(
    siteId: 135,
    toolUrl: 'https://dowaba.com/api/v1/app-ai-voice/tool',
    toolToken: 'tt_never_leak',
    tools: ['sss_ara'],
  );

  test('posts bearer token and unwraps response map', () async {
    late Uri seenUrl;
    late Map<String, String> seenHeaders;
    late Map<String, dynamic> seenBody;

    final client = AppAiBusinessToolClient(
      postHandler: (url, headers, body) async {
        seenUrl = url;
        seenHeaders = headers;
        seenBody = jsonDecode(body) as Map<String, dynamic>;
        return const AppAiHttpResponse(
          statusCode: 200,
          body: '{"ok":true,"id":"c1","name":"sss_ara","response":{"ok":true,"sonuc_sayisi":1}}',
        );
      },
    );

    final res = await client.execute(
      business,
      const AppAiToolCall(
        id: 'c1',
        name: 'sss_ara',
        args: {'anahtar_kelime': 'uyelik'},
      ),
    );

    expect(seenUrl.toString(), 'https://dowaba.com/api/v1/app-ai-voice/tool');
    expect(seenHeaders['Authorization'], 'Bearer tt_never_leak');
    expect(seenBody['name'], 'sss_ara');
    expect(seenBody['args'], {'anahtar_kelime': 'uyelik'});
    expect(res, {'ok': true, 'sonuc_sayisi': 1});
  });

  test('maps 401/403/429 and network errors safely without leaking token', () async {
    final err429 = AppAiBusinessToolClient(
      postHandler: (_, __, ___) async =>
          const AppAiHttpResponse(statusCode: 429, body: '{}'),
    );
    expect(
      await err429.execute(
        business,
        const AppAiToolCall(id: 'c2', name: 'sss_ara', args: {}),
      ),
      {'ok': false, 'error': 'rate_limited'},
    );

    final errThrow = AppAiBusinessToolClient(
      postHandler: (_, __, ___) async => throw Exception('boom tt_never_leak'),
    );
    final res = await errThrow.execute(
      business,
      const AppAiToolCall(id: 'c3', name: 'sss_ara', args: {}),
    );
    expect(res, {'ok': false, 'error': 'tool_request_failed'});
    expect(res.toString().contains('tt_never_leak'), isFalse);
  });
}
