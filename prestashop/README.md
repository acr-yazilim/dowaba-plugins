# DoWaba AI for PrestaShop

PrestaShop 1.7, 8 ve 9 mağazasını **DoWaba AI**'ya bağlar. Müşteriler **WhatsApp** ve **Instagram** üzerinden ürün arar, karşılaştırır, siparişini sorar ve sipariş verir.

[![PrestaShop](https://img.shields.io/badge/PrestaShop-1.7%20to%209.2-orange?logo=prestashop)](https://www.prestashop.com/)
[![PHP](https://img.shields.io/badge/PHP-7.1+-purple?logo=php)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](../opencart/LICENSE)

## 📥 Edinme — PrestaShop Addons (resmi dağıtım)

### 🛒 [PrestaShop Addons — DoWaba AI](https://addons.prestashop.com/en/customer-service/97927-dowaba-ai-sell-on-whatsapp-instagram-tiktok.html)

> Modül **yalnızca PrestaShop Addons üzerinden** dağıtılır (paid listing). Doğrudan ZIP linki kaldırıldı.

### DoWaba kullanımı — kullandıkça öde

Modül satın alımı ve PrestaShop Business Care, DoWaba kullanımından ayrıdır. DoWaba hesabınızda
aylık abonelik zorunluluğu olmadan kredi yükleyip yapay zeka kullandıkça ödeyebilirsiniz; kendi
yapay zeka sağlayıcı anahtarınız gerekmez. Mağazaya bağlanmak için üretilen **bağlayıcı API key**
ise gereklidir. Yanıt maliyeti modele ve konuşmaya göre değişir; bakiye bittiğinde yapay zeka
yanıtları duraklar. İsteğe bağlı abonelik planları ayrıca sunulur.

Güncel fiyatlar ve hesap makinesi: [dowaba.com/fiyatlandirma](https://dowaba.com/fiyatlandirma).
Mağaza açıklaması ve görsel yönetimi: dowaba deposu `magaza-basvuru/prestashop-magaza-kaydi.md`.

## Kurulum

1. PrestaShop yönetiminde **Modules > Module Manager > Upload a module** ile ZIP dosyasını yükle, **Configure**'a tıkla.
2. **Create a free account** ile DoWaba hesabı aç ve orada mağazan için bir site oluştur.
3. PrestaShop'a dön, **Connect to DoWaba**'ya, sonra **Finish on DoWaba**'ya tıkla. Adres ve anahtar doldurulmuş gelir.
4. DoWaba panelinde WhatsApp ya da Instagram'ı bağla.

Ayrıntılı kılavuz: `src/dowaba_ai/docs/readme_en.pdf` (ayrıca `fr`, `es`, `it`).

## 10 fonksiyon

| Fonksiyon | Ne yapar | İzin |
|---|---|---|
| `psm_product_search`, `psm_product_detail`, `psm_product_compare` | Ürün bulur, varyantlarıyla anlatır, karşılaştırır | okuma |
| `psm_stock_check`, `psm_category_list` | Stok ve kategoriler | okuma |
| `psm_order_status` | Sipariş durumu; sipariş referansı + e-posta ya da siparişteki kanıtlı WhatsApp numarası ister | okuma |
| `psm_customer_lookup`, `psm_cart_recover` | Müşteriyi tanır, açık sepetini okur; yalnız WhatsApp | okuma |
| `psm_order_preview`, `psm_order_confirm` | Özet gösterir, müşteri evet deyince siparişi açar | yazma |

## Kod nerede

| Yer | İş |
|---|---|
| `src/dowaba_ai/dowaba_ai.php` | Kurulum ve modül ekranı |
| `src/dowaba_ai/controllers/front/manifest.php` | DoWaba'nın okuduğu fonksiyon listesi |
| `src/dowaba_ai/controllers/front/api.php` | Asistanın çağrıları; işi `classes/` yapar |
| `i18n/texts.json` | Modül ekranının çevirileri |
| `marketing/guide/` | Kılavuz metinleri ve PDF üretici |

`manifest.php` değişirse `Dowaba_Ai::MANIFEST_REVISION` sayısını artır: modül ekranı mağazaya "yeniden bağlan" der.

## Test

```bash
./build.sh                                                  # söz dizimi, çeviri ve birim testleri + ZIP
docker compose -f docker/docker-compose.yml up -d --wait    # üç mağaza: PrestaShop 1.7.8 (8178), 8.2 (8091), 9.2 (8192)
./test/run.sh                                               # ZIP'i üçüne kurar, HTTP ve tarayıcı testlerini aynı anda koşar
./test/run.sh 82                                            # yalnız bir mağaza; bellek azsa mağazaları sırayla dene
docker compose -f docker/docker-compose.yml down -v         # mağazaları kapatır ve verilerini siler
```

## 🛠️ Geliştirici / Marketplace

- 📦 Addons Marketplace yayın + validation süreci, 99 € fee, validator compliance, 9.0 uyumluluk → **dowaba deposu `magaza-basvuru/prestashop-magaza-kaydi.md`**
- 📋 Submission öncesi adım-adım hazırlık → dowaba deposu `magaza-basvuru/prestashop.md`

## 🆘 Destek

- 📧 [dowaba.com/destek](https://dowaba.com/destek)
- 💬 [GitHub Issues](https://github.com/acr-yazilim/dowaba-plugins/issues)
