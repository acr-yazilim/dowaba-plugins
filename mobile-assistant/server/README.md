# Dowaba sunucu kitaplıkları — bilet isteği

Kullanıcı mobil uygulamada asistanı açınca sunucunuz Dowaba'dan tek kullanımlık bir açılış adresi alır.
İstek Widget Secret ile imzalanır: `X-Dowaba-Signature = hex(HMAC-SHA256("<timestamp>.<ham gövde>", widget_secret))`.
Sır ağdan geçmez. Zaman damgası saniyedir ve 60 saniyeden eski olamaz; aynı imza ikinci kez kabul edilmez.

| Dil | Dosya | Kullanım |
|---|---|---|
| PHP 8.1+ | [`php/DowabaAssistant.php`](php/DowabaAssistant.php) | `(new \Dowaba\DowabaAssistant('dsk_...', getenv('DOWABA_WIDGET_SECRET')))->createTicket($user->id, ['code_challenge' => $challenge])` |
| Node 18+ | [`node/index.js`](node/index.js) | `await createTicket({ apiKey, widgetSecret, userId, codeChallenge })` |
| Python 3.9+ | [`python/dowaba_assistant.py`](python/dowaba_assistant.py) | `create_ticket(api_key, widget_secret, user_id, code_challenge=challenge)` |

Hepsi `{ url, expires_in }` döner; hata durumunda Dowaba'nın hata kodunu taşıyan bir istisna atar
(`hosted_assistant_disabled`, `signature_invalid`, `timestamp_expired`, `user_id_invalid` …).
Çıkış, hesap silme ya da yetki kaldırmada `revokeSessions(userId)` kullanıcının bütün açık oturumlarını kapatır.

Kurallar:
1. `userId` oturumdaki gerçek kullanıcıdır; uygulamadan gelen değere güvenmeyin.
2. `code_challenge` Dowaba Flutter paketinden gelir; olduğu gibi iletin.
3. Bilet ucunuz yalnız oturum açmış kullanıcıya yanıt verir ve `Cache-Control: no-store` döner.
4. Widget Secret'ı ortam değişkeninde tutun; uygulama paketine, tarayıcıya ya da git'e koymayın.

Örnek uç: [`node/example-server.js`](node/example-server.js) (Flutter örnek uygulamasıyla denemek için).
