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
   Sayfa menüde **Customer Service > DoWaba AI** altındadır.
2. **Start**'a bas, e-posta adresini yaz ve gelen 6 haneli kodu gir. DoWaba hesabın böyle açılır.
3. Aynı sayfada asistanı kendi ürünlerinle dene, sonra WhatsApp ya da Instagram'ı bağla.

Mağaza adresi `https` olmalı ve internetten açılmalı. Ekranı kullanamayan mağaza aynı sayfadaki **Advanced: connect by hand**
bölümünden bağlanır: DoWaba'da hesap ve site aç, **Connect to DoWaba**'ya, sonra **Finish on DoWaba**'ya tıkla.

Ayrıntılı kılavuz: `src/dowaba_ai/docs/readme_en.pdf` (ayrıca `fr`, `es`, `it`).

## Modül ekranı

Mağaza sahibi hesabını, deneme sohbetini, kanallarını ve kredisini mağaza panelinden çıkmadan görür.

- Tarayıcı yalnız mağazayla konuşur; DoWaba'ya isteği mağazanın sunucusu atar. **Start**'a basılmadan hiçbir bilgi gitmez.
- Mağazanın DoWaba sırrı veritabanında şifreli durur. Mağaza anahtarının yalnız özeti saklanır.
- Kanal bağlamak ve DoWaba paneline geçmek için tarayıcı bir kez e-posta koduyla onaylanır. Başka bir yönetici kendi
  tarayıcısında aynı şeyi yapar.
- Hesabı yalnız mağazanın ana yöneticisi (SuperAdmin) açar.
- E-posta DoWaba'da kayıtlıysa mağaza sahibi DoWaba'da oturum açıp mağazayı onaylar. Bu mağazanın asistanı ve kanalları DoWaba
  panelinden yönetilir; ekran durumu gösterir ve panele bağlantı verir.
- Modülü yeniden kuran mağaza aynı e-posta adresine gelen kodla eski asistanına döner.
- Yapay zeka cevapları ücretlidir; kredi DoWaba panelinde yüklenir.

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
| `src/dowaba_ai/dowaba_ai.php` | Kurulum ve modül sayfası |
| `src/dowaba_ai/views/js/screen.js`, `views/css/screen.css` | Ekran. PrestaShop'a bağlı değildir; metinleri ve adresleri sayfadaki JSON'dan alır |
| `src/dowaba_ai/classes/Screen.php` | Ekranın sunucu tarafı: tarayıcının isteğini süzer, DoWaba'ya iletir |
| `src/dowaba_ai/classes/ScreenTexts.php` | Ekranın İngilizce metinleri |
| `src/dowaba_ai/classes/Client.php`, `Registration.php` | dowaba.com istekleri; mağazanın kaydı ve şifreli sırrı |
| `src/dowaba_ai/classes/Manifest.php` | DoWaba'ya giden fonksiyon listesi |
| `src/dowaba_ai/controllers/front/api.php` | Asistanın çağrıları; işi `classes/` yapar |
| `i18n/texts.json` | Modül ekranının çevirileri |
| `marketing/guide/` | Kılavuz metinleri ve PDF üretici |

Fonksiyon listesi değişirse `DowabaManifest::REVISION` sayısını artır: elle bağlanmış mağaza "yeniden bağlan" uyarısını görür.
Ekranla bağlanan mağaza yeni listeyi kendisi gönderir.

## Test

```bash
./build.sh                                                  # söz dizimi, çeviri ve birim testleri + ZIP
docker compose -f docker/docker-compose.yml up -d --wait    # üç mağaza: PrestaShop 1.7.8 (8178), 8.2 (8091), 9.2 (8192)
./test/run.sh                                               # ZIP'i üçüne kurar, HTTP ve tarayıcı testlerini aynı anda koşar
./test/run.sh 82                                            # yalnız bir mağaza; bellek azsa mağazaları sırayla dene
docker compose -f docker/docker-compose.yml down -v         # mağazaları kapatır ve verilerini siler
```

Ekranın testleri (`test/screen_test.py`) dowaba.com yerine `test/fake_dowaba.py` ile koşar. Ekranı elle denemek için sahte sunucuyu
başlat ve deneme mağazasına adresini yaz:

```bash
python3 test/fake_dowaba.py 9092
docker exec dwb-ps-82 sh -c "echo \"<?php define('DOWABA_AI_SERVER', 'http://host.docker.internal:9092');\" > config/defines_custom.inc.php"
```

## 🛠️ Geliştirici / Marketplace

- 📦 Addons Marketplace yayın + validation süreci, 99 € fee, validator compliance, 9.0 uyumluluk → **dowaba deposu `magaza-basvuru/prestashop-magaza-kaydi.md`**
- 📋 Submission öncesi adım-adım hazırlık → dowaba deposu `magaza-basvuru/prestashop.md`

## 🆘 Destek

- 📧 [dowaba.com/destek](https://dowaba.com/destek)
- 💬 [GitHub Issues](https://github.com/acr-yazilim/dowaba-plugins/issues)
