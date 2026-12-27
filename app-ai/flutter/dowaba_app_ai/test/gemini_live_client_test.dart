import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:dowaba_app_ai/dowaba_app_ai.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeSocket implements AppAiSocket {
  final controller = StreamController<dynamic>.broadcast();
  final List<String> sent = [];
  int? _closeCode;
  String? _closeReason;

  @override
  Stream<dynamic> get stream => controller.stream;

  @override
  int? get closeCode => _closeCode;

  @override
  String? get closeReason => _closeReason;

  @override
  void add(String data) => sent.add(data);

  @override
  Future<void> close([int? code, String? reason]) async {
    _closeCode = code;
    _closeReason = reason;
    await controller.close();
  }

  Future<void> simulateRemoteClose(int code, String reason) async {
    _closeCode = code;
    _closeReason = reason;
    await controller.close();
  }
}

void main() {
  test('masks access_token and builds query URI cleanly', () {
    final session = AppAiSessionToken.fromJson({
      'token': 'secret_tok_999',
      'ws_url': 'wss://dowaba.com/voice-live/app-ai?foo=bar',
      'provider': 'gemini',
      'model': 'gemini-3.8-live',
      'voice_id': 'Leda',
      'key_source': 'platform',
      'max_duration_seconds': 300,
    });

    final uri = DowabaGeminiLiveClient.buildSocketUri(session);
    expect(uri.queryParameters['foo'], 'bar');
    expect(uri.queryParameters['access_token'], 'secret_tok_999');
    expect(
      DowabaGeminiLiveClient.maskWsUrl(uri.toString()),
      contains('access_token=%2A%2A%2A'),
    );
  });

  test('routes business vs local tool calls, handles binary frames, and maps close code', () async {
    final fakeSocket = _FakeSocket();
    final audioChunks = <Uint8List>[];
    final transcripts = <AppAiTranscriptEvent>[];
    AppAiCloseReason? closedReason;
    int? closedCode;
    final localCalls = <String>[];

    final businessClient = AppAiBusinessToolClient(
      postHandler: (url, headers, body) async {
        return const AppAiHttpResponse(
          statusCode: 200,
          body: '{"ok":true,"response":{"ok":true,"answer":"42"}}',
        );
      },
    );

    final client = DowabaGeminiLiveClient(
      businessToolClient: businessClient,
      socketConnector: (_) async => fakeSocket,
      onAudioReceived: audioChunks.add,
      onTranscript: transcripts.add,
      onLocalToolCall: (call) async {
        localCalls.add(call.name);
        return {'ok': true, 'saved': true};
      },
      onClosed: (reason, code, _) {
        closedReason = reason;
        closedCode = code;
      },
    );

    final session = AppAiSessionToken.fromJson({
      'token': 'tok_abc',
      'ws_url': 'wss://dowaba.com/voice-live/app-ai',
      'provider': 'gemini',
      'model': 'gemini-3.8-live',
      'voice_id': 'Leda',
      'key_source': 'platform',
      'transport': 'gateway',
      'max_duration_seconds': 300,
      'business': {
        'site_id': 135,
        'tool_url': 'https://dowaba.com/api/v1/app-ai-voice/tool',
        'tool_token': 'tt_abc',
        'tools': ['sss_ara'],
      },
    });

    await client.connect(session);
    expect(fakeSocket.sent.length, 1);
    expect(jsonDecode(fakeSocket.sent.first)['setup']['model'], 'models/gemini-3.8-live');

    // Binary UTF-8 JSON audio + transcript frame
    final audioBytes = Uint8List.fromList([1, 2, 3, 4]);
    fakeSocket.controller.add(utf8.encode(jsonEncode({
      'serverContent': {
        'inputTranscription': {'text': 'Merhaba'},
        'outputTranscription': {'text': 'Selam!'},
        'modelTurn': {
          'parts': [
            {
              'inlineData': {
                'mimeType': 'audio/pcm;rate=24000',
                'data': base64Encode(audioBytes),
              },
            },
          ],
        },
      },
    })));
    await Future<void>.delayed(Duration.zero);
    expect(audioChunks.length, 1);
    expect(audioChunks.first, audioBytes);
    expect(transcripts.map((e) => '${e.speaker}:${e.text}').toList(), ['user:Merhaba', 'assistant:Selam!']);

    // Mixed tool call frame: business + local
    fakeSocket.controller.add(jsonEncode({
      'toolCall': {
        'functionCalls': [
          {'id': 'b1', 'name': 'sss_ara', 'args': {'anahtar_kelime': 'fiyat'}},
          {'id': 'l1', 'name': 'antrenman_kaydet', 'args': {'hareket': 'squat'}},
        ],
      },
    }));
    await Future<void>.delayed(const Duration(milliseconds: 20));

    expect(localCalls, ['antrenman_kaydet']);
    final toolResp = jsonDecode(fakeSocket.sent.last) as Map<String, dynamic>;
    final responses = toolResp['toolResponse']['functionResponses'] as List<dynamic>;
    expect(responses.length, 2);
    expect(responses[0], {'id': 'b1', 'name': 'sss_ara', 'response': {'ok': true, 'answer': '42'}});
    expect(responses[1], {'id': 'l1', 'name': 'antrenman_kaydet', 'response': {'ok': true, 'saved': true}});

    // Gateway credit exhaustion close code 4402
    await fakeSocket.simulateRemoteClose(4402, 'credit_exhausted');
    await Future<void>.delayed(Duration.zero);
    expect(closedReason, AppAiCloseReason.creditExhausted);
    expect(closedCode, 4402);
  });
}
