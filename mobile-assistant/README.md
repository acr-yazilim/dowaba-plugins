# Dowaba Mobil Entegrasyon Kiti — SDK

Dowaba asistanını mobil uygulamanızın içine **bir günde** ekleyin.
Müşteri rehberi: https://dowaba.com/uygulama-ici-asistan · Sesli AI ve kredi SDK'sı: [`../app-ai/`](../app-ai/)

| Parça | Yer | Ne yapar |
|---|---|---|
| Sunucu kitaplıkları | [`server/`](server/) | PHP, Node, Python: `createTicket(userId)` — imzalı bilet isteği, sır ağdan geçmez. |
| Flutter paketi | [`flutter/dowaba_assistant/`](flutter/dowaba_assistant/) | `DowabaAssistant(ticketProvider: ...)` — Dowaba'nın sunduğu tam ekran sohbeti açar. |
| Ortak test vektörü | [`server/test-vector.json`](server/test-vector.json) | İmza ve PKCE değerleri; bütün kitaplıklar ve Dowaba sunucusu aynı sonucu üretir. |

## Akış

1. Uygulama (Flutter paketi) bir PKCE doğrulayıcısı üretir, özetini sunucunuza gönderir.
2. Sunucunuz, oturumdaki kullanıcı için kitaplıkla Dowaba'dan bilet ister ve dönen `url`'yi verir.
3. Paket adresi web görünümünde açar; Dowaba oturumu, belirteci ve yenilemeyi kendisi yönetir.

## Testler

```bash
php server/php/tests/run.php
(cd server/node && npm test)
(cd server/python && python3 -m unittest -v test_dowaba_assistant)
(cd flutter/dowaba_assistant && flutter test)
```

Durum: `HOSTED_ASSISTANT_ENABLED` `dowaba.com` üzerinde açıktır. Paketler bu repodan doğrudan kullanılabilir (pub.dev / npm / PyPI / Packagist yayınları henüz yapılmadı).
