# DoWaba Plugins

[DoWaba](https://dowaba.com) için resmi e-commerce platform entegrasyonları. Her plugin, kendi platformunun ürün/sipariş/müşteri verilerini DoWaba AI'ya **HTTP function** olarak sunar.

[![OpenCart Marketplace](https://img.shields.io/badge/OpenCart_Marketplace-Live-success?logo=opencart)](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=48534)
[![PrestaShop Addons](https://img.shields.io/badge/PrestaShop_Addons-Live-success?logo=prestashop)](https://addons.prestashop.com/en/customer-service/97927-dowaba-ai-sell-on-whatsapp-instagram-tiktok.html)
[![Latest Release](https://img.shields.io/github/v/release/acr-yazilim/dowaba-plugins?label=Latest%20Release)](https://github.com/acr-yazilim/dowaba-plugins/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](./opencart/LICENSE)

---

## 🎯 Ne Yapıyor?

Müşteriler **WhatsApp**, **Instagram DM**, **TikTok** üzerinden yazıyor. DoWaba AI mağazandan **canlı** veri çekip cevaplıyor, ürün karşılaştırıyor, müşteri onayıyla sipariş açıyor.

```
Müşteri Instagram'dan: "iPhone 15 Pro var mı?"
   ↓
DoWaba AI → mağazadan canlı → "Evet, 64.999 TL stokta"
   ↓
Müşteri: "Sipariş et" → AI özet → "Onaylıyor musun?" → "Evet"
   ↓
✅ Mağaza siparişi #12345 oluştu
```

## 📦 Plugins — Direkt Download

| Platform | En Son Versiyon | ZIP Download | Marketplace |
|---|---|---|---|
| **PrestaShop 1.7 – 9.2** | **v0.2.12** | — (yalnızca Addons üzerinden) | ✅ [PrestaShop Addons](https://addons.prestashop.com/en/customer-service/97927-dowaba-ai-sell-on-whatsapp-instagram-tiktok.html) |
| **OpenCart 4.x** | **v0.2.24** | [⬇️ OC4 ZIP](https://github.com/acr-yazilim/dowaba-plugins/releases/download/opencart-v0.2.24/dowaba_ai.ocmod.zip) | [📦 OpenCart Marketplace](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=48534) |
| **OpenCart 3.x** | **v0.2.24** | [⬇️ OC3 ZIP](https://github.com/acr-yazilim/dowaba-plugins/releases/download/opencart-v0.2.24/dowaba-opencart-oc3-0.2.24.ocmod.zip) | [📦 OpenCart Marketplace](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=48534) (aynı listing) |
| **WooCommerce 9.0+** (WordPress 6.5+) | **v0.4.2** | [⬇️ ZIP indir](https://github.com/acr-yazilim/dowaba-plugins/releases/download/woocommerce-v0.4.2/dowaba-ai-0.4.2.zip) | ⏳ WordPress.org başvurusu hazırlanıyor |
| **Magento 2.4.x** | **v0.1.5** | [⬇️ ZIP indir](https://github.com/acr-yazilim/dowaba-plugins/releases/download/magento-v0.1.5/dowaba-magento-aiconnector-0.1.5.zip) | ⏳ Adobe Commerce Marketplace submission |
| **Shopify** | — | Shopify App Store'dan kurulur (dosya yok) | ⏳ App Store incelemesi; henüz yayında değil |
| **ikas** | — | DoWaba panelinden bağlanır (dosya yok) | Kendi ikas panelinde açılan özel uygulamayla bağlanır ([ikas.md](./ikas.md)); ikas App Store başvurusu hazırlanıyor |
| **Shopier · İdeaSoft · T-Soft · Ticimax · N11 · Hepsiburada · Pazarama · Çiçeksepeti · BigCommerce · Wix** | — | Panelden bağlanır (download yok) | ✅ Beta — API anahtarı yapıştır, kod DoWaba backend'inde (bu repoda dosya yok) |

> 📋 **Tüm release'ler ve eski sürümler:** [GitHub Releases](https://github.com/acr-yazilim/dowaba-plugins/releases)

## 🚀 Hızlı kurulum

### PrestaShop
1. **[🛒 PrestaShop Addons'tan edin](https://addons.prestashop.com/en/customer-service/97927-dowaba-ai-sell-on-whatsapp-instagram-tiktok.html)** (resmi dağıtım — ZIP yalnızca Addons üzerinden verilir)
2. PrestaShop BO → Modules → Module Manager → Upload a module → ZIP'i sürükle
3. **Configure** → API key + Manifest URL üret → DoWaba paneline Bundle Import yap

### OpenCart
1. Mağazanın versiyonuna göre ZIP indir:
   - [⬇️ OC4 ZIP](https://github.com/acr-yazilim/dowaba-plugins/releases/download/opencart-v0.2.24/dowaba_ai.ocmod.zip) — **adı `dowaba_ai.ocmod.zip` kalmalı, değiştirme** (OC4 zip adından `code` okuyor)
   - [⬇️ OC3 ZIP](https://github.com/acr-yazilim/dowaba-plugins/releases/download/opencart-v0.2.24/dowaba-opencart-oc3-0.2.24.ocmod.zip)
2. Admin → Extensions → Installer → Upload → ZIP'i yükle → Install
3. Extensions → Extensions → Modules → DoWaba AI → Install (yeşil +) → Edit
4. **DoWaba'ya bağlan** düğmesine bas → DoWaba formu dolu açılır → işletmeni seç → **Bağla ve İçe Aktar**

### WooCommerce
1. [⬇️ WooCommerce ZIP](https://github.com/acr-yazilim/dowaba-plugins/releases/download/woocommerce-v0.4.2/dowaba-ai-0.4.2.zip) indir
2. WP admin → Plugins → Add New → Upload Plugin → ZIP'i yükle → Activate
3. Kurulum ekranı açılır (WooCommerce → DoWaba AI) → **Connect to DoWaba** → işletmeni seç
4. Eski "dowaba-ai" eklentisi (0.3.1 ve öncesi) varsa önce onu devre dışı bırak ve sil

### Magento 2
1. [⬇️ Magento ZIP](https://github.com/acr-yazilim/dowaba-plugins/releases/download/magento-v0.1.5/dowaba-magento-aiconnector-0.1.5.zip)'i Magento kökünde aç (`app/code/Dowaba/AiConnector`) — *Composer/Packagist paketi Adobe Marketplace onayıyla birlikte yayınlanacak*
2. `bin/magento module:enable Dowaba_AiConnector && bin/magento setup:upgrade && bin/magento cache:flush`
3. Admin → **Dowaba AI → Setup & Settings** → **Connect to DoWaba** → DoWaba formu dolu açılır → işletmeni seç → **Bağla ve İçe Aktar**

Detaylı kurulum: her plugin'in kendi README'sinde.

## Mobil & Uygulama SDK'lari

E-ticaret eklentilerinin yaninda kendi mobil ya da web uygulamaniza DoWaba eklemek icin iki resmi SDK klasoru bulunur:

| Paket | Yol | Ne Icin? |
|---|---|---|
| **DoWaba App AI** (sesli asistan + kredi + isletme araclari) | [`app-ai/`](./app-ai/) | Kendi uygulamanizda Gemini Live / OpenAI / ElevenLabs ses oturumlari, HMAC v1 sunucu istemcileri (PHP/Node/Python), Flutter ses istemcisi, `AI_AGENT_GUIDE.md` |
| **Hazir Asistan Ekrani** (WebView yazili sohbet kiti) | [`mobile-assistant/`](./mobile-assistant/) | `POST /api/assistant/tickets` sunucu kitaplari (PHP/Node/Python) + Flutter `dowaba_assistant` paketi |

Panel yonetimi: [dowaba.com/admin/app-ai](https://dowaba.com/admin/app-ai) · Gelistirici rehberi: [dowaba.com/gelistirici-rehberi](https://dowaba.com/gelistirici-rehberi)

## 📁 Repo yapısı

```
dowaba-plugins/
├─ app-ai/                # Mobil & web sesli AI SDK (HMAC v1 + Gemini Live + isletme araclari)
│  ├─ AI_AGENT_GUIDE.md   # Cursor / Claude / Codex icin tek sayfa kurulum standardi
│  ├─ test-vector.json    # Ortak HMAC-SHA256 v1 test vektorleri
│  ├─ server/{php,node,python}/
│  └─ flutter/dowaba_app_ai/
├─ mobile-assistant/      # Hazir WebView sohbet kiti (bilet API + Flutter dowaba_assistant)
│  ├─ server/{php,node,python}/
│  └─ flutter/dowaba_assistant/
├─ opencart/              # OpenCart 3.x + 4.x dual support
│  ├─ src/{oc3,oc4}/      # Platform-spesifik kaynak
│  ├─ docker/             # Lokal test
│  ├─ marketing/          # Banner, screenshot guide, listing copy
│  ├─ CHANGELOG.md
│  └─ README.md
├─ woocommerce/           # WordPress + WooCommerce
│  ├─ dowaba-ai-chatbot-for-woocommerce.php  # Plugin main file
│  ├─ includes/           # Auth, ScopeGuard, AuditLogger, OrderPreview, Manifest, Api, Admin
│  ├─ admin/views/        # Settings page
│  ├─ docker/             # Lokal WP+WC test
│  └─ readme.txt          # wp.org format
├─ magento/               # Magento 2.4.x (Dowaba_AiConnector)
│  ├─ src/Dowaba/AiConnector/   # Modül kaynağı (etc/, Controller/, Model/, Block/, view/, i18n/)
│  ├─ docker/             # test mağazası: Magento + MySQL + OpenSearch
│  ├─ marketing/          # Listing, privacy, submission checklist
│  ├─ build.sh            # app/code zip + Marketplace package zip
│  ├─ CHANGELOG.md
│  └─ README.md
├─ .github/workflows/     # GH Actions release per platform
├─ LESSONS_LEARNED.md     # 🧠 Retrospective + reusable patterns
└─ README.md              # bu dosya
```

## 🛡️ Güvenlik (her plugin'de)

| Katman | Detay |
|---|---|
| Bearer auth | SHA-256 hashed token, plain key never stored |
| IP whitelist | Opsiyonel. DoWaba çıkış adresleri (23.12.2026 ölçüldü): `116.202.235.124, 2a01:4f8:2b02:2d5::2`. İkisi birlikte yazılır. |
| Scope guard | `read` default ON, `write` default OFF |
| Order confirmation | 2-step preview → "yes" → confirm (replay-protected) |
| Audit log | 30-day retention, viewable in admin |
| Compliance | GDPR + KVKK uyumlu |

## 🌍 Dil Desteği

- **Plugin admin**: 🇬🇧 English + 🇹🇷 Türkçe
- **AI customer chat**: 30+ languages (TR, EN, AR, DE, ES, FR, RU, ...)

## 📚 Documentation

- [LESSONS_LEARNED.md](./LESSONS_LEARNED.md) — Mimari pattern, reusable artifacts, bug catalog
- [PLUGIN_DEV_GUIDE.md](./PLUGIN_DEV_GUIDE.md) — Yeni platform yazma rehberi (tek otorite)
- [opencart/README.md](./opencart/README.md) — OpenCart-spesifik
- [woocommerce/README.md](./woocommerce/README.md) — WooCommerce-spesifik
- [magento/README.md](./magento/README.md) — Magento 2-spesifik

## 💰 Ücret

Eklentiler ücretsizdir (MIT). DoWaba hesabı gerekir; DoWaba ücretli bir hizmettir. Güncel fiyatlar tek yerdedir: https://dowaba.com/fiyatlandirma

## 🆘 Destek

- 📧 [dowaba.com/destek](https://dowaba.com/destek)
- 💬 [GitHub Issues](https://github.com/acr-yazilim/dowaba-plugins/issues)
- 📚 [API Docs](https://dowaba.com/api-docs/)

## 📜 Lisans

[MIT](./opencart/LICENSE) — Aydın Acar (DoWaba) © 2026
