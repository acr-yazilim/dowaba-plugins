# dowaba_app_ai Example

`lib/main.dart`, sunucunuzdan alinan `AppAiSessionToken` JSON yanitini `DowabaGeminiLiveClient` ile acmanin en kisa ornegini gosterir.

Gercek cihazda mikrofon kaydi (`16 kHz PCM16 mono`) ve hoparlor cikisi (`24 kHz PCM16 mono`) icin kendi tercih ettiginiz ses paketini baglayip `client.sendPcm16kAudio(chunk)` ve `onAudioReceived` geri cagrimlarina iletin.
