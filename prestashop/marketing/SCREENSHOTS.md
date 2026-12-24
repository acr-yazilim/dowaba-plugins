# Mağaza görselleri

Mağaza kuralı ([kaynak](https://helpcenter-partners.prestashop.com/hc/en-us/articles/20177440553874)): her dil için ayrı set,
en az 3 görsel; modül ekranı (back office) ve müşterinin gördüğü yüz (front office) ayrı gösterilir. Her iki kenar
1000–2000 piksel, dosya 2 MB altında.

| Sıra | İngilizce | Fransızca, İspanyolca, İtalyanca |
|---|---|---|
| 1 | `upload/01-live-catalog.jpg` | `upload/01-live-catalog-<dil>.jpg` |
| 2 | `upload/03-confirmed-orders.jpg` | `upload/03-confirmed-orders-<dil>.jpg` |
| 3 | `upload/02-pay-as-you-go.jpg` | `screenshots/module-<dil>-1-start.png` |
| 4 | `screenshots/module-page-en.png` | `screenshots/module-<dil>-2-connected.png` |
| 5 | | `screenshots/module-<dil>-3-settings.png` |

`upload/` tanıtım görselidir, üzerinde "Illustrative example" (ya da o dildeki karşılığı) yazar. `screenshots/` gerçek modül
ekranıdır (1400x1140). `guide/panel-*` kesitleri 1000 pikselden küçüktür; mağaza onları reddeder.

Ekranda "yalnız yerel ağda çalışıyor" uyarısı görünmesin: modül ayarında "herkese açık adres" alanına örnek bir adres
(`https://boutique.example.com`) yaz, sonra ekranı çek.

## Modül ekranını yeniden çekmek

`test/admin_test.py` her dilde ekranı çeker: `SHOTS=<klasör> ./test/run.sh`. Kılavuzun kullandığı kesitler `panel-<dil>-1-start.png` ve
`panel-<dil>-2-finish.png` adıyla çıkar; `marketing/guide/` klasörüne kopyala ve `python3 marketing/guide/build.py` koş.
Herkese açık görselde API anahtarı görünmesin: mağaza görseli için anahtar üretilmeden önceki "start" ekranını kullan.
`screenshots/02…05` dosyaları 0.2.9 ekranlarıdır; yeni gönderimde kullanılmaz.
