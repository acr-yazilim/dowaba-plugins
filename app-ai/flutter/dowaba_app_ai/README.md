# dowaba_app_ai (Flutter / Dart SDK)

DoWaba App AI ile alinan kisa omurlu **Gemini Live** oturum belirtecini telefonda calistirmak icin sifir bagimlilikli Flutter/Dart paketi.

## Ozellikler

- `AppAiSessionToken` ve `AppAiBusinessSession` JSON ayristirma.
- `DowabaGeminiLiveClient`:
  - `ws_url` adresine `access_token` ekler, hata/gunluk ciktilarinda belirtecleri maskeler.
  - Hem ikili (`Uint8List` UTF-8 JSON) hem metin WebSocket cercevelerini cozer.
  - `16 kHz PCM16` mikrofon parcalarini gonderir, `24 kHz PCM16` ses cikisini iletir.
  - `toolCall` cagrilarini otomatik ayirir: `business.tools` icindekileri `POST https://dowaba.com/api/v1/app-ai-voice/tool` ucuna yollar, digerlerini `onLocalToolCall` geri cagrimina verir.
  - `toolCallCancellation` ile iptal edilen cagrilari atlar.
  - Ses gecidi kapanis kodlarini (`4402` kredi bitti, `4408` sure doldu, `1008`/`1009` sinir asildi, `1011` saglayici hatasi, `1012` servis yenileniyor) `AppAiCloseReason` olarak bildirir.
- `AppAiBusinessToolClient`: `Authorization: Bearer <tool_token>` ile dogrudan DoWaba isletme islemlerini cagirir.

## Kullanim

```dart
final client = DowabaGeminiLiveClient(
  onAudioReceived: (pcm24k) => player.write(pcm24k),
  onTranscript: (event) => debugPrint('${event.speaker}: ${event.text}'),
  onLocalToolCall: (call) async {
    if (call.name == 'antrenman_kaydet') {
      return {'ok': true, 'saved': true};
    }
    return {'ok': false, 'error': 'unknown_tool'};
  },
  onClosed: (reason, code, message) {
    if (reason == AppAiCloseReason.creditExhausted) {
      // Kullaniciya kredi yukleme ekrani goster.
    }
  },
);

await client.connect(sessionTokenFromYourServer);
client.sendPcm16kAudio(micChunk);
```

## Test

```bash
flutter test
```
