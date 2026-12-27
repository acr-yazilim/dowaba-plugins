import 'package:dowaba_app_ai/dowaba_app_ai.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('parses session token with business block and gateway transport', () {
    final token = AppAiSessionToken.fromJson({
      'token': 'tok_123',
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
        'tool_token': 'tt_secret',
        'tools': ['sss_ara', 'sss_detay'],
      },
    });

    expect(token.isGateway, isTrue);
    expect(token.hasBusiness, isTrue);
    expect(token.business!.siteId, 135);
    expect(token.business!.hasTool('sss_ara'), isTrue);
    expect(token.business!.hasTool('local_tool'), isFalse);
  });

  test('maps voice gateway close codes accurately', () {
    expect(AppAiCloseReason.fromCloseCode(1000), AppAiCloseReason.normal);
    expect(
      AppAiCloseReason.fromCloseCode(4402),
      AppAiCloseReason.creditExhausted,
    );
    expect(AppAiCloseReason.fromCloseCode(4408), AppAiCloseReason.maxDuration);
    expect(
      AppAiCloseReason.fromCloseCode(1008),
      AppAiCloseReason.limitExceeded,
    );
    expect(
      AppAiCloseReason.fromCloseCode(1009),
      AppAiCloseReason.limitExceeded,
    );
    expect(
      AppAiCloseReason.fromCloseCode(1011),
      AppAiCloseReason.upstreamError,
    );
    expect(AppAiCloseReason.fromCloseCode(1012), AppAiCloseReason.shutdown);
    expect(AppAiCloseReason.fromCloseCode(4999), AppAiCloseReason.unknown);
  });
}
