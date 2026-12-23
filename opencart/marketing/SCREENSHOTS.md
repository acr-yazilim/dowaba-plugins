# Marketplace ekran görüntüleri

Eklenti ekranları gerçek ekrandan, betikle alınır:

```bash
bash docker/setup.sh 8080
python3 test/browser.py --screenshots
bash docker/setup.sh down
```

| Dosya | Ne gösterir | Kaynak |
|---|---|---|
| `screenshots/01-connect.png` | Kurulumdan sonraki ilk ekran, tek düğme | betik |
| `screenshots/02-settings.png` | İzinler: sipariş oluşturma kapalı gelir | betik |
| `screenshots/03-chat.png` | Gerçek bir WhatsApp ya da site sohbeti: ürün sorusu ve cevap | elle |
| `screenshots/04-inbox.png` | DoWaba gelen kutusu | elle |

Elle alınanlarda:

- Kendi deneme mağazan ve kendi numaran kullanılır. Gerçek müşterinin konuşması kullanılmaz.
- Telefon numarası, e-posta ve anahtar görünmez.
- Konuşma gerçekten yaşanmış olmalı; cevap elle yazılmaz.

Afiş (`banner-710x380.*`, `thumbnail-260x152.*`, `banner.svg`) **eskidir**: TikTok satışı vaat ediyor ve v0.2.1 yazıyor. Yeni
sürümü tasarım kuralına göre üretilir.
