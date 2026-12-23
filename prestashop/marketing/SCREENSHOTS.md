# Mağaza görselleri

Mağaza kuralı ([kaynak](https://helpcenter-partners.prestashop.com/hc/en-us/articles/20177440553874)): her dil için ayrı set,
en az 3 görsel; modül ekranı (back office) ve müşterinin gördüğü yüz (front office) ayrı gösterilir. Her iki kenar
1000–2000 piksel, dosya 2 MB altında.

| Sıra | Görsel | Durum |
|---|---|---|
| 1 | `upload/01-live-catalog.jpg` | Tanıtım görseli, İngilizce; üzerinde "Illustrative example" yazar |
| 2 | `upload/03-confirmed-orders.jpg` | Tanıtım görseli, İngilizce |
| 3 | `upload/02-pay-as-you-go.jpg` | Tanıtım görseli, İngilizce |
| 4 | `screenshots/module-page-<dil>.png` | Gerçek modül ekranı: `en`, `fr`, `es`, `it` |

Eksik: 1–3 numaralı tanıtım görsellerinin Fransızca, İspanyolca ve İtalyanca sürümleri. Bunlar yalnız ImageGen ile üretilir.

## Modül ekranını yeniden çekmek

`test/admin_test.py` her dilde ekranı çeker: `SHOTS=<klasör> ./test/run.sh`. Kılavuzun kullandığı kesitler `panel-<dil>-1-start.png` ve
`panel-<dil>-2-finish.png` adıyla çıkar; `marketing/guide/` klasörüne kopyala ve `python3 marketing/guide/build.py` koş.
Herkese açık görselde API anahtarı görünmesin: mağaza görseli için anahtar üretilmeden önceki "start" ekranını kullan.
`screenshots/02…05` dosyaları 0.2.9 ekranlarıdır; yeni gönderimde kullanılmaz.
