# Dowaba AI for Magento 2

> 🇹🇷 **Türkçe** | [🇬🇧 English below](#english)

Magento 2 (Adobe Commerce / Open Source) mağazalarını **Dowaba AI**'ya bağlar. Müşteriler WhatsApp / Instagram / Mail / Voice (telefon) kanallarından doğal dilde ürün arar, karşılaştırır, sipariş verir. 7/24 AI asistan, Türkçe + 30+ dil.

[![Latest Release](https://img.shields.io/badge/latest-v0.1.5-blue)](https://github.com/acr-yazilim/dowaba-plugins/releases/tag/magento-v0.1.5)
[![Magento 2.4.x](https://img.shields.io/badge/Magento-2.4.x-success)](https://magento.com/)
[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%E2%80%938.3-777bb3)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](./LICENSE)

> **Modül adı:** `Dowaba_AiConnector` · **Composer:** `dowaba/module-ai-connector`

---

## 🎯 Ne yapar?

```
Müşteri WhatsApp'tan: "iPhone 15 var mı?"
   ↓
Dowaba AI → Magento'dan stok+fiyat çeker → "Evet, 64.999 TL stokta ✅"
   ↓
Müşteri: "Sipariş etmek istiyorum"
   ↓
AI özet gösterir → "Onaylıyor musun?" → Müşteri "Evet"
   ↓
✅ Sipariş #000000123 oluştu (mağazanın kargo, vergi ve ödeme ayarlarıyla)
```

## ✨ 10 AI Function

| Function | Scope | Ne yapar? |
|---|---|---|
| 🔍 `mgm_product_search` | read | Ad/SKU ile ürün ara: bugün geçerli, vergi dahil fiyatla |
| 📦 `mgm_product_detail` | read | Tam ürün bilgisi + özellikler |
| ⚖️ `mgm_product_compare` | read | 2-3 ürünü yan yana karşılaştır |
| 📊 `mgm_stock_check` | read | Hızlı stok kontrolü: bütün depolar, bekleyen siparişler düşülmüş |
| 🗂️ `mgm_category_list` | read | Kategori ağacı |
| 📋 `mgm_order_status` | read | Sipariş takibi (sipariş numarası ve siparişteki e-posta birlikte) |
| 👤 `mgm_customer_lookup` | read | Yazan kişinin adı ve son 5 siparişi (yalnız WhatsApp, kanıtlanmış numara) |
| 🛒 `mgm_cart_recover` | read | Yazan kişinin kayıtlı sepeti (yalnız WhatsApp, kanıtlanmış numara) |
| ✅ `mgm_order_preview` | **write** | Gerçek Magento sepetinden toplam: vergi, kargo, indirim. Sipariş açmaz |
| ✅ `mgm_order_confirm` | **write** | Müşteri onaylayınca siparişi açar; yinelenen onay ikinci sipariş açmaz |

## 🚀 Kurulum

### 1. Modülü yükle

**A) Composer (önerilen, yayınlandığında):**
```bash
composer require dowaba/module-ai-connector
```

**B) Manuel (zip):** [Releases](https://github.com/acr-yazilim/dowaba-plugins/releases)'ten `dowaba-magento-aiconnector-X.Y.Z.zip` indir, Magento kök dizininde aç:
```bash
unzip dowaba-magento-aiconnector-X.Y.Z.zip   # → app/code/Dowaba/AiConnector/...
```

### 2. Etkinleştir

```bash
bin/magento module:enable Dowaba_AiConnector
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode'da
bin/magento cache:flush
```

`setup:upgrade` `dowaba_ai_audit` ve `dowaba_ai_preview` tablolarını (declarative schema) otomatik oluşturur.

Mağazanın Base URL'si yazılı olmalıdır (Stores → Configuration → General → Web). `{{base_url}}` ile manifest adres vermez.

### 3. DoWaba'ya bağla

1. Admin → **Dowaba AI → Setup & Settings** → **Connect to DoWaba** düğmesine bas. Düğme anahtarı üretir, modülü ve okuma iznini açar.
2. DoWaba yeni sekmede formu doldurulmuş olarak açılır. Hesabın yoksa orada aç. İşletmeni seç ve **Bağla ve İçe Aktar** düğmesine bas.
3. Asistanın sipariş de açmasını istiyorsan aynı ekranda **Write scope** kutusunu işaretle ve kaydet. Düğme bu izne dokunmaz.

Düğme, internetten ulaşılan ve https kullanan mağazada görünür. Ekran, eksik olan şeyi yazar.

Aynı ekranda **IP whitelist** (opsiyonel; DoWaba çıkış adresleri `116.202.235.124, 2a01:4f8:2b02:2d5::2`) ve bağlantı testi de vardır.

### 4. Düğme olmadan bağlama

1. Aynı ekranda **Connect by copy and paste** bölümünü aç, anahtarı üret ve kopyala (`mgm_...`, bir kez gösterilir).
2. **Manifest URL**'yi kopyala (`https://mağazan.com/dowaba_ai/manifest`). **Module enabled** kutusunu işaretle ve kaydet.
3. [dowaba.com](https://dowaba.com) → Siteler → [siten] → **Entegrasyonlar → Bundle Import** → ikisini yapıştır → **İçe Aktar**.

### 5. Test

WhatsApp Business hattından müşteri olarak yazın: **"iPhone modelleriniz neler?"** — AI mağazandan canlı çekip cevap vermeli.

### Güncelleme

Yeni dosyaları yükleyin, `bin/magento setup:upgrade` ve `bin/magento setup:di:compile` çalıştırın. Sonra DoWaba panelinde manifesti yeniden içe aktarın. 0.1.2'den eski
fonksiyon tanımları bu sürümle çalışmaz.

## 🛡️ Güvenlik

| Katman | Detay |
|---|---|
| **Bearer auth** | `Authorization: Bearer mgm_xxxxx` (sha256 hash karşılaştırma, plain DB'de YOK) |
| **Yedek başlık** | `Authorization` başlığını PHP'ye vermeyen sunucularda anahtar `X-Dowaba-Key` başlığından okunur; adresten okunmaz |
| **Kimlik** | Sohbette yazılan telefon ya da e-posta kanıt sayılmaz. Müşteri kaydı yalnız WhatsApp'ta, gönderenin kanıtlanmış numarasıyla açılır |
| **Kişisel veri** | Yalnız istek gövdesinde gider; web sunucusunun erişim günlüğüne yazılmaz |
| **IP whitelist** | Opsiyonel, virgüllü liste — Dowaba'nın 2 prod IP'si önerilir |
| **Scope guard** | `read` default ON, `write` default OFF — sipariş oluşturma bilinçli açılır |
| **Order preview** | Sipariş yaratmadan önce müşteri özet onayı zorunlu. Onayı tek istek alır; toplam değiştiyse yeniden sorulur |
| **Mağaza adresi** | Yalnız mağaza ayarlarından okunur; isteğin `Host` başlığına güvenilmez |
| **Audit log** | API istekleri `dowaba_ai_audit` tablosuna yazılır (reddedilenler dakikada en çok 30 satır), 30 gün retention (lazy purge) |
| **CSRF** | API endpoint'i Bearer auth ile korunur (CSRF bypass — machine-to-machine) |

## 📊 Uyumluluk

| | Magento 2.4.4 – 2.4.7+ | PHP |
|---|---|---|
| **v0.1.x** | ✅ Open Source & Adobe Commerce | 8.1 / 8.2 / 8.3 |

## 🐳 Geliştirme

```bash
# Build (iki paket: app/code zip + Marketplace package)
bash build.sh
# → dist/dowaba-magento-aiconnector-X.Y.Z.zip   (Magento kökünde aç)
# → dist/Dowaba_AiConnector-X.Y.Z.zip           (Marketplace upload)

# Test mağazası ve testler (Docker; ilk kurulum yaklaşık 10 dakika)
bash docker/setup.sh
python3 test/shop_test.py http://localhost:8087 dwb-mag-web      # müşteri, sipariş, e-posta
python3 test/product_test.py http://localhost:8087 dwb-mag-web   # arama, fiyat ve stok
PLAYWRIGHT=/yol/node_modules/playwright/index.mjs node test/browser.mjs http://localhost:8087 dwb-mag-web   # ayar ekranı (Chromium, WebKit)
php test/unit_test.php               # Magento gerekmez
```

> Ayrıntı: [docker/README.md](./docker/README.md).

## 📚 Dokümantasyon

- 📋 [CHANGELOG](./CHANGELOG.md)
- 🏪 [Marketplace Listing](./marketing/MARKETPLACE_LISTING.md) (TR) · [EN](./marketing/MARKETPLACE_LISTING_EN.md)
- 🔒 [Privacy Policy](./marketing/PRIVACY.md) — KVKK + GDPR
- ✅ [Submission Checklist](./marketing/SUBMISSION_CHECKLIST.md)
- 🧭 Plugin mimarisi: [../PLUGIN_DEV_GUIDE.md](../PLUGIN_DEV_GUIDE.md)

## 🆘 Destek

- 📧 [dowaba.com/destek](https://dowaba.com/destek)
- 💬 [GitHub Issues](https://github.com/acr-yazilim/dowaba-plugins/issues)

## 📜 Lisans

[MIT](./LICENSE) — Aydın Acar (Dowaba) © 2026

---

<a name="english"></a>

## 🇬🇧 English

**Dowaba AI for Magento 2** connects your Magento store (Open Source or Adobe Commerce) to Dowaba AI. Customers chat with an AI assistant via WhatsApp / Instagram DM / Email / Voice — searching products, comparing, and placing orders in natural language. 24/7 multilingual (TR + 30 languages).

### Features

10 AI functions: product search/detail/compare, stock check, category list, order status, customer lookup, cart recovery, **2-step confirmed order create** (preview → customer "yes" → confirm).

### Quick install

```bash
composer require dowaba/module-ai-connector     # or unzip the app/code package at Magento root
bin/magento module:enable Dowaba_AiConnector
bin/magento setup:upgrade && bin/magento cache:flush
```

Then Admin → **Dowaba AI → Setup & Settings** → press **Connect to DoWaba**. The button makes the key, switches the module on and opens [dowaba.com](https://dowaba.com) with the form filled in. Choose your business and press **Connect & Import**. The button needs a public https address. Without it, use **Connect by copy and paste** on the same page.

### Security

Customer data only for the proven sender of a WhatsApp message; one order only with its number and e-mail address together. Personal data in the request body, key in a header. Bearer token (sha256 hashed), optional IP whitelist, scope guard (read/write toggles), order totals from the real Magento cart, one yes makes one order (5 min TTL), store address only from the settings, audit log (30-day retention), CSRF-exempt machine-to-machine API.

### Compatibility

| Version | Magento | PHP |
|---|---|---|
| **v0.1.x** | 2.4.4 – 2.4.7+ | 8.1 / 8.2 / 8.3 |

### Support

- 📧 [dowaba.com/destek](https://dowaba.com/destek) · 💬 [GitHub Issues](https://github.com/acr-yazilim/dowaba-plugins/issues)

[MIT License](./LICENSE).
