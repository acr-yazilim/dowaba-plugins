# DoWaba AI for OpenCart

> [English](#english) | Türkçe aşağıda

[![OpenCart Marketplace](https://img.shields.io/badge/OpenCart_Marketplace-DoWaba-blue?logo=opencart)](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=48534)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](./LICENSE)

DoWaba; WhatsApp, Instagram, Messenger, Telegram, e-posta ve site sohbetinde müşterilere cevap veren yapay zeka
asistanıdır. Bu eklenti onu OpenCart mağazasına bağlar: asistan mağazanın gerçek ürün, fiyat ve stoğuyla cevap verir.

## Kurulum

1. `dowaba_ai.ocmod.zip` dosyasını [Marketplace](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=48534)
   ya da [Releases](https://github.com/acr-yazilim/dowaba-plugins/releases) sayfasından indir. Aynı dosya OpenCart 3 ve 4'te
   çalışır. **Adını değiştirme**: OpenCart 4 eklenti kodunu dosya adından okur.
2. OpenCart yönetimi → **Extensions → Installer** → dosyayı yükle. OpenCart 4'te aynı sayfadaki listede yeşil artı
   düğmesine (**Install**) bas.
3. **Extensions → Extensions → Modules → DoWaba AI** → yeşil artı (**Install**), sonra kalem (**Edit**).
4. **Başla** düğmesine bas. E-posta adresini yaz, belgeleri oku ve onayla. E-postana gelen kodu gir. Mevcut hesabın varsa DoWaba’da mağazayı onaylayıp bu sayfaya dön.
5. Asistanı mağazandaki bir ürünle dene. Kanal belgelerini onaylayıp WhatsApp veya Instagram’ı bağla.

Mağazadan açtığın hesapta **Kredi satın al** düğmesiyle tutarı ve tahmini cevap sayısını görebilirsin. TL için PayTR aynı sayfada, dolar için Stripe yeni sekmede açılır. Ödeme onaylanınca bakiyen yenilenir. Faturalar ve paketler için DoWaba paneli bağlantısını kullan.

Yeni ekran için mağaza adresinin herkese açık olması ve HTTPS kullanması gerekir. Ekran kullanılamıyorsa **Elle bağlantı, ayarlar ve istek kaydı** bölümündeki **DoWaba'ya bağlan** düğmesini kullanabilirsin. Bu bölümde eski bağlantını da yönetebilirsin.

### Sorun olursa

| Belirti | Çözüm |
|---|---|
| Bağlantı kurulmuyor | Eklenti ekranında **Bağlantıyı denetle** düğmesine bas; engeli ve çözümünü yazar. |
| DoWaba "zaten bağlı" diyor | **Mevcut bağlantıyı değiştir** kutusunu işaretle. |
| Bütün istekler 403 "IP not whitelisted" | **Ayarlar → İzinli IP adresleri** kutusunu boşalt. DoWaba 06.10.2026'da adres değiştirdi. |
| OpenCart 4 "extension already installed" diyor | Aşağıdaki yükseltme adımlarını uygula. |

### Yükseltme

- **OpenCart 3:** yeni zip'i yükle. Ayarlar ve anahtar kalır.
- **OpenCart 4:** kurucu var olan dosyanın üzerine yazmaz. Önce **Extensions → Modules → DoWaba AI → Uninstall**, sonra
  **Installer** sayfasında **Uninstall** ve **Delete**. Ardından yeni zip'i kur ve modülü yeniden **Install** et.
  Mağaza içinden açtığın hesabı yeniden bağlamak için **Başla** düğmesine bas ve aynı e-posta adresini kullan.

## Fonksiyonlar

| Fonksiyon | Ne yapar |
|---|---|
| `opc_product_search` | Ad, anahtar kelime ya da ürün koduyla arar |
| `opc_product_detail` | Fiyat, stok, açıklama, özellikler, görseller |
| `opc_product_compare` | 2-3 ürünü karşılaştırır |
| `opc_stock_check` | Ürün numarası, SKU ya da model ile stok |
| `opc_category_list` | Kategoriler |
| `opc_order_status` | Sipariş numarası + siparişin e-postası ile durum |
| `opc_customer_lookup` | Yazan kişinin adı ve son 5 siparişi. Yalnız WhatsApp'ta, kanıtlanmış numarayla |
| `opc_cart_recover` | Mağazanın giriş sayfası (kayıtlı müşteri sakladığı sepeti orada görür) |
| `opc_order_preview` | Sipariş özeti: ürünler, kargo, vergi, toplam. Mağazaya yazmaz |
| `opc_order_confirm` | Özet onaylanınca kapıda ödemeli misafir siparişi oluşturur. Tutar değiştiyse sipariş açmaz, yeni özet verir |

Son iki fonksiyon mağaza sahibi **Ayarlar → DoWaba sipariş oluşturabilir** iznini açana kadar 403 döner.

## Güvenlik

- Anahtar `Authorization: Bearer opc_...` ve `X-Dowaba-Key` başlıklarında gelir, adreste gitmez; mağazada yalnız sha256 özeti durur.
- Müşteri bilgisi istek adresinde gitmez (POST gövdesi). Yanıtlar önbelleğe alınmaz.
- Bağlama adresinde anahtar `#` bölümündedir; tarayıcı o bölümü sunucuya göndermez.
- Sipariş iki adımlıdır. Özet 5 dakika geçerlidir ve yalnız bir sipariş açar; fiyat ve stok onayda yeniden denetlenir.
- İstekler mağazadaki `dowaba_audit` tablosuna yazılır (varsayılan 30 gün). Anahtarsız isteklerden dakikada en çok 30 satır yazılır.

## Denenen sürümler

OpenCart 4.1.0.4, 4.0.2.3, 3.0.5.1 (PHP 8.3) ve 3.0.3.9 (PHP 7.4), MariaDB 11.

## Geliştirme

Ekran testinde PHP CLI (cURL, OpenSSL, mbstring, PDO SQLite), Python 3.9+, Playwright, Chromium, WebKit ve Twig gerekir.
Test, OpenCart 4 kaynaklarındaki Twig’i kullanabilir (`docker/data/src` veya `DWB_OC_SRC`). Kaynaklar yoksa Twig’i ayrı kurabilirsin.

```bash
mkdir -p test/output
composer --working-dir=test/output require twig/twig:^3
python3 -m pip install playwright
python3 -m playwright install chromium webkit
bash build.sh
python3 test/screen_test.py
```

Tarayıcı testi iki paketi geçici dizinde açar. Mağaza verileri, hesaplar ve ödeme sayfaları deneme amaçlıdır. Gerçek ödeme alınmaz.

```bash
bash test/run.sh            # mağaza gerektirmeyen hızlı denetimler
bash test/e2e.sh            # dört sürümü sırayla açar, zip'i kurar, bütün akışı dener ve kapatır
bash docker/setup.sh 8080   # elle denemek için bir mağaza açar (portlar 8080-8083)
bash build.sh               # dist/ altına zip üretir
bash docker/setup.sh down   # açık mağazayı ve verisini siler
```

- `src/oc3/`: OpenCart 3 dosyaları. `src/oc4/`: OpenCart 4 dosyaları. Sürüm numarası yalnız `src/oc4/install.json` içindedir.
- [CHANGELOG](./CHANGELOG.md) · [Marketplace metni](./marketing/MARKETPLACE_LISTING_EN.md) ·
  [Gizlilik](./marketing/PRIVACY.md)

Destek: [dowaba.com/destek](https://dowaba.com/destek) · [GitHub Issues](https://github.com/acr-yazilim/dowaba-plugins/issues) · Lisans: [MIT](./LICENSE)

---

<a name="english"></a>

## English

DoWaba is an AI assistant that answers your customers on WhatsApp, Instagram, Messenger, Telegram, e-mail and your website
chat. This extension connects it to OpenCart, so it answers with the real products, prices and stock of your store.

### Setup

1. Download `dowaba_ai.ocmod.zip` from the [Marketplace](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=48534)
   or [Releases](https://github.com/acr-yazilim/dowaba-plugins/releases). The same file works on OpenCart 3 and 4. **Do not rename it**:
   OpenCart 4 takes the extension code from the file name.
2. OpenCart admin → **Extensions → Installer** → upload the file. On OpenCart 4 press the green plus button
   (**Install**) in the list on the same page.
3. **Extensions → Extensions → Modules → DoWaba AI** → green plus (**Install**), then the pencil (**Edit**).
4. Press **Start**, enter your email address, review the terms and enter the code sent to you. If you already have an account, approve the store in DoWaba and return here.
5. Try the assistant with a product from your store, review the channel documents and connect WhatsApp or Instagram.

For a store-created account, **Buy credit** shows amounts and estimated replies. PayTR opens in the store for TRY. Stripe opens in a new tab for USD. Your balance updates after payment confirmation.

The new screen needs a public HTTPS store address. If unavailable, use **Connect to DoWaba** under **Manual connection, settings and request log**.

### If something does not work

| Problem | Fix |
|---|---|
| The connection fails | Press **Check connection** on the extension screen. It tells you what blocks the connection. |
| DoWaba says the store is already connected | Tick **Replace existing connection**. |
| Every request returns 403 "IP not whitelisted" | Empty **Settings → Allowed IP addresses**. DoWaba changed its addresses on 6 October 2026. |
| OpenCart 4 says the extension is already installed | Uninstall the module, then uninstall and delete it on the Installer page, then install the new file. For store-created accounts, press Start and use the same email address to reconnect. |

Tested with OpenCart 4.1.0.4, 4.0.2.3, 3.0.5.1 (PHP 8.3) and 3.0.3.9 (PHP 7.4).
