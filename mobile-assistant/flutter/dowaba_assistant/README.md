# dowaba_assistant

Dowaba yapay zekâ asistanını Flutter uygulamanızın içinde tam ekran açar. Asistan sayfası, belirteç üretimi,
belirteç yenileme ve izinli alan adı Dowaba'dadır; siz yalnız sunucunuzdan bilet adresi döndürürsünüz.

## 1. Sunucunuz: bilet ucu

Kullanıcı oturumunuzla korunan bir uç açın. Uç, gelen `code_challenge` ile Dowaba'dan bilet ister ve `url`'yi döner.
Sunucu kitaplıkları (PHP, Node, Python): [`../../server/`](../../server/).

```js
// Node — Express örneği
app.post('/dowaba-ticket', requireLogin, async (req, res) => {
  const { url } = await createTicket({
    apiKey: process.env.DOWABA_API_KEY,
    widgetSecret: process.env.DOWABA_WIDGET_SECRET,
    userId: req.user.id,
    name: req.user.name,
    locale: 'tr',
    codeChallenge: req.body.code_challenge,
  });
  res.set('Cache-Control', 'no-store').json({ url });
});
```

## 2. Uygulamanız: bileşen

```dart
DowabaAssistant(
  ticketProvider: (codeChallenge) async {
    final res = await myApi.post('/dowaba-ticket', {'code_challenge': codeChallenge});
    return res['url'] as String;
  },
)
```

- Sekmeler arasında durumu korumak için bileşeni `IndexedStack` içinde tutun.
- Çıkışta: `DowabaAssistantController.logout()` ve sunucunuzda `revokeSessions(userId)`.
- Dış bağlantılar sistem tarayıcısında açılır (`onOpenUrl` ile değiştirebilirsiniz).
- Oturum düşerse paket kendiliğinden yeni bilet alır (60 saniyede en çok 3 kez); sonra hata ekranı ve
  "Yeniden dene" gösterilir (`errorBuilder` ile değiştirebilirsiniz).
- Olaylar: `onEvent` → `ready`, `session_expired`, `open_url`, `error`.

## Güvenlik

- Paket her açılışta bir PKCE doğrulayıcısı üretir; doğrulayıcı uygulamanın belleğinde kalır ve adresin `#v=`
  parçasıyla sayfaya gider (sunucuya ve günlüklere gitmez). Sızan bir bilet adresi doğrulayıcı olmadan açılmaz.
- Yalnız `https://dowaba.com/asistan-ekrani/<bilet>` biçimindeki adres açılır.
- Widget Secret uygulamada YOKTUR; yalnız sunucunuzda.

## Platformlar

iOS ve Android (`webview_flutter`). Web derlemesi desteklenmez; web uygulamaları Dowaba widget gömme yolunu
kullanır (https://dowaba.com/uygulama-ici-asistan).

## Örnek

[`example/`](example/): `flutter create --platforms=android,ios .` ve
`flutter run --dart-define=TICKET_ENDPOINT=https://sunucunuz/dowaba-ticket`.
