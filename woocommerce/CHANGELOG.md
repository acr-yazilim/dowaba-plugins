# Changelog

## [0.4.2] - 2026-12-24 — Aramada satılan ürün kaybolmaz

### Düzeltildi

- **Asistan, satışta olan bir ürünü bulamayabiliyordu.** Sonuç sınırı, gizli ürünler ayıklanmadan önce uygulanıyordu. Aranan
  sözcük çok sayıda gizli, yalnız mağaza sayfasında görünen ya da parolalı üründe de geçiyorsa satılan ürün listeye giremiyordu.
  Sınır artık yalnız ziyaretçinin aramada bulabildiği ürünleri sayar. Kategori adıyla aramada da kural aynıdır.

## [0.4.1] - 2026-12-23 — Müşteri numarası kesin eşleşir

### Güvenlik

- **WhatsApp'tan yazan kişi, numarası benzeyen başka bir müşteriyle eşleşebiliyordu.** Anlamı kesin olmayan yazım artık kanıt
  sayılmaz: kimse seçilmez, asistan sipariş numarası ve e-posta ister.
  - İtalya, Fildişi Sahili, Benin, Kongo ve San Marino'da baştaki sıfır numaranın parçasıdır: `0331 1234567` ile `331 1234567`
    iki ayrı kişinindir.
  - Almanya, Avusturya, İsveç, Finlandiya, Lüksemburg, Endonezya ve Myanmar'da ülke koduyla ama `+` olmadan yazılan numara iki
    anlama gelir (`49 211 234567`). Öbür ülkelerde bu yazım en az 11 haneyse tanınır (`905321234567`).
  - Dahili numara (`… / 56`, `… - 56`), `00` dışındaki çıkış kodları (`001 65…`) ve ülkesi bilinmeyen müşterinin `00` ile yazdığı
    numara eşleşmez.
  - `+` işaretinden önce görünmez bir karakter ya da sözcük varsa (`Tel: +90 532…`) numara yerel sanılmaz; ülke koduyla okunur.
    İşaret sözcüğe aitse (`WhatsApp+ 532…`) numara eşleşmez.
  - Rakamlardan biri başka bir yazıdansa (`０`, `٠`) numara eşleşmez.
- Aynı kısa numara iki kayıtta farklı yazılmışsa ikinci kayıt gözden kaçabiliyordu. Artık bulunur ve kimse seçilmez. Son haneleri
  aynı 200'den çok kayıt varsa da kimse seçilmez.
- Müşterinin adresinde ülke varsa `0532 123 45 67`, `0090 532…` ve `90532…` yazımları eskisi gibi tanınır. `+90 532…` ülke
  olmadan da tanınır.

## [0.4.0] - 2026-12-23 — WordPress.org'a hazırlık

### ⚠️ Değişen ad

- Eklentinin adı **DoWaba AI Chatbot for WooCommerce**, klasörü ve ana dosyası `dowaba-ai-chatbot-for-woocommerce` oldu
  (eski ana dosya: `dowaba-ai.php`). Neden: WordPress.org, adında "WhatsApp" ya da "Instagram" geçen eklentiyi yükleme
  anında kendiliğinden reddeder; klasör, ana dosya ve metin alanı (text domain) aynı olmalıdır.
- **0.3.x'ten geçiş:** yeni eklentiyi kurun, eskisini devre dışı bırakıp silin, WooCommerce → DoWaba AI ekranından yeniden
  bağlanın. İki eklenti birlikte etkinse yenisi çalışmaz ve uyarı gösterir; site bozulmaz.
- **Yeniden bağlanmak şarttır.** Eski eklenti silinirken erişim anahtarını da siler; yeniden bağlanana kadar bot mağazayı
  okuyamaz. DoWaba'nın bağlantı ekranında "Mevcut bağlantıyı değiştir" kutusunu işaretleyin; fonksiyon listesi o zaman
  yenilenir. Eski liste e-postayı ve telefonu istek adresinde gönderiyordu (`GET /order/5?email=…`,
  `GET /customer/lookup?phone=…`); bu iki adres kalktı ve 404 döner.

### Eklenen

- Etkinleştirince kurulum ekranı kendiliğinden açılır. İlk ekranda iki düğme var: "DoWaba'ya bağlan" ve "Hesabım yok:
  hesap aç ve bağlan". Anahtar üretme ve modülü açma adımı kalktı; düğme ikisini de yapar.
- `buy_url`: ürünü sepete koyup ödeme sayfasını açan bağlantı (WooCommerce 10+).
- Seçenekli üründe varyasyonlar ve fiyat aralığı (`variations`, `price_max`).
- Bağlantı denemesi: REST API'yi engelleyen eklentiyi ve `Authorization` başlığını silen sunucuyu ayırt eder.
- Türkçe çeviri (`languages/`), HPOS ve blok ödeme sayfası uyum beyanı.
- IP listesinde aralık (CIDR) ve IPv6 desteği.

### Düzelen

- Sipariş toplamı artık WooCommerce'in kendi sepetiyle hesaplanır: kargo bölgeleri, vergi, ücretsiz kargo sınırı ve stok
  kuralları. Önceden kodda sabit 49 TL kargo ve sabit "TR" ülkesi vardı.
- Ödeme bağlantısı (`payment_url`) çalışır. Kapıda ödeme artık müşteri adına seçilmez.
- Seçenekli ürünün fiyatı 0 görünüyordu. Stoğu sayılmayan ürün "0 adet" görünüyordu. Özellikler ad yerine numara dönüyordu.
- Taslak, özel ve parolalı ürünler artık hiçbir fonksiyondan okunamaz.
- `wcm_cart_recover` olmayan bir sepet için bağlantı uydurmaz; kayıtlı sepet yoksa 404 döner.
- E-postasız siparişe sahte adres (`guest@dowaba.local`) yazılmaz. Eski siparişler de bu adresle sorgulanamaz.
- İade kaydının numarası sipariş gibi sorgulanınca hata oluşmaz.

### Güvenlik

- **Müşteri verisi yalnız sahibine açılır.** `wcm_customer_lookup` ve `wcm_cart_recover` önceden sohbette yazılan her
  telefon ya da e-posta için ad, sipariş ve sepet dönüyordu; Instagram'dan yazan biri başkasının numarasını yazıp
  siparişlerini görebilirdi. Artık kimlik yalnız DoWaba'nın imzalı WhatsApp mesajından doldurduğu `identity_channel` ve
  `identity_phone` alanlarından gelir. Başka kanalda ya da numara yoksa yanıt 403 `identity_not_verified` olur ve bot
  `wcm_order_status`'a (sipariş numarası + e-posta) yönlenir.
- İki fonksiyondan `phone`, `email` ve `customer_id` parametreleri kalktı. Yanıtta e-posta, telefon ve müşteri numarası yok.
- Aynı numara iki hesapta varsa hiçbiri seçilmez.
- Telefon karşılaştırması sıkılaştı. `+` ya da `00` ile yazılan numaranın tek anlamı vardır; ülke kodundan sonraki sıfır
  atılmaz (`+39 06…`). Fatura ülkesi boş olan müşteride mağazanın ülkesi varsayılmaz. WooCommerce'in ülke kodu yerine alan
  kodlu ya da birden çok değer verdiği ülkelerde (Dominik Cumhuriyeti, Porto Riko, Jersey) yalnız ülke kodu kullanılır.
- `wcm_order_status` ve `wcm_customer_lookup` artık POST ile ve JSON gövdeyle çağrılır. E-posta ve telefon istek adresine,
  dolayısıyla sunucunun erişim günlüğüne düşmez. Adreste gelen kişisel veri okunmaz.
- Katalog görünürlüğü "Gizli" olan ürün ve onun varyasyonları hiçbir fonksiyondan okunamaz, sepete ve siparişe girmez.
- Anahtarsız istekler çağrı kaydını şişiremez: dakikada en çok 30 satır yazılır, bağlantı kapalıyken hiç yazılmaz.
- Bir önizleme aynı anda gelen birden çok onayda da yalnız bir sipariş oluşturur.
- Onaydan sonra fiyat değiştiyse sipariş oluşmaz (409), müşteriye yeniden sorulur.
- Yanıtlar sayfa önbelleğine alınmaz (`no-store`). Hatanın iç metni yanıta yazılmaz.
- Eski ayar ekranındaki örnek IP adresleri kaldırıldı: DoWaba 06.10.2026'da adres değiştirdi ve o adresleri yazan mağaza
  DoWaba'yı engelliyordu. Güncelleme, listede bu iki adres varsa yenileriyle değiştirir; öteki adreslere dokunmaz.

### Testler

- `test/run.sh`: Plugin Check 2.2.0, WordPress 7.2 + WooCommerce 11.4.1, WordPress 6.5 + WooCommerce 9.0, gerçek HTTP
  istekleri, 0.3.1'den geçiş ve silme.

## [0.3.1] - 2026-06-01 — Tek-tık "Connect to DoWaba" + canlı doğrulama

### Added
- Ayar ekranına **"Connect to DoWaba"** butonu → `dowaba.com/admin/connect?platform=woocommerce&manifest=…` (manifest pre-filled). **Regenerate API Key** sonrası plain key butonun URL fragment'ine (`#k=`) eklenir → tam tek-tık (PrestaShop paritesi; fragment sunucuya/log'a gitmez).

### ✅ Test — 2026-06-01 (CANLI)
- Docker WP 6.7 + WooCommerce 9.5.1 (localhost:8090), gerçek wp-admin "DoWaba AI Settings".
- Connect butonu **render oluyor** ✓; href doğrulandı: `dowaba.com/admin/connect?platform=woocommerce&manifest=<…/wp-json/dowaba/v1/manifest>` ✓; manifest input dolu ✓.
- **Görsel + fonksiyon e2e (CANLI, görselli seed ürün):** product_search → `cover` + `thumb` (300×300) ✓;
  product_detail → `gallery_images` **3 görsel** (`is_cover`/`position`/`thumb`/`medium`/`full`) ✓; **10/10
  fonksiyon** doğru (compare 2-id validasyonu, stock=100, order/customer IDOR guard, cart_recover OK,
  write'lar scope-guard ile default-deny; scope açılınca order_preview→order_confirm **gerçek sipariş #14**
  447 USD).

## [0.3.0] - 2026-05-28

### Added — Görsel desteği (tüm kanallar)

- **Ürün listesinde `cover` field** (`woocommerce_single` ~600×600, fallback `full`) — mevcut `thumb` (300×300) korundu. AI'a iki boyut da expose edildi.
- **Ürün detayında `gallery_images[]` dizisi** — kapak + tüm WC `gallery_image_ids` her biri için `{thumb, medium, full, is_cover, position, alt}` döner. AI artık ürün galerisinden çoklu görsel okur, "kapak + 2 ek = max 3" kuralıyla kanallara native attach edilir.
- **Karşılaştırma response'unda `cover`** — `shape_product` generic değiştiği için 2-3 ürün karşılaştırmada her birinin kapak görseli otomatik döner.

### Fixed — Dowaba template engine path uyumu

- **`/product/{id}` → `/product/{{arg.product_id}}`**, **`/order/{id}` → `/order/{{arg.order_id}}`** — Dowaba runtime sadece `{{arg.X}}` double-brace template'leri parse eder; `{id}` single-brace WordPress REST regex sözdizimi literal kalıyordu → `wcm_product_detail` ve `wcm_order_status` her çağrıda 404 dönüyordu. OpenCart v0.2.12'de aynı düzeltme yapılmıştı; WooCommerce'te bu sürüme kadar kaçmıştı.

### Backend (Dowaba ana repo, eşzamanlı destek)

- `UnifiedAIService.FUNCTION_CALLING_RULES` SHOP GÖRSEL DESTEĞİ bloku eklendi (`[GORSEL:url]` direktifi + zorunlu format + yasak markdown image syntax).
- `AiMediaTagParser` markdown image fallback (`![alt](url)` + `[![alt](img)](link)` yakalar — AI prompt'tan saparsa kanal yine görseli attach eder).
- `MarkdownHelper.toHtml` negative lookbehind `(?<!\[GORSEL:)` ile linkifier tag URL'lerini bozmaz.
- `HttpHandler` GET fix: `Http::get($url, [])` Guzzle URL'in query string'ini strip ediyordu → `$query = null` (manuel inşa edilen `?q=...&limit=...` korunur).
- `BundleImportController` response'a `is_active` field + dinamik note ("otomatik aktive edildi" vs "tek tek aktive et") — `auto_activate: true` bundle'lar yanıltıcı pasif uyarısı göstermez.

### Notes

- Manifest schema `wcm_*` (v0.2.0'dan beri), 10 function aynı slug'lar. Migration gerekmez — mevcut Bundle Import "Var olanı güncelle" ile alınır, eski function tanımları yeni cover/gallery field tanımları + path template ile değişir.
- Live tested: WP 6.7 + WC 9.5.2 + PHP 8.2 + cloudflared tunnel + Dowaba prod site_id=76. `iphone var mı` → 2 ürün cover grid (Widget HTML), `iphone 15 pro detay` → 3 görsel galeri.

## [0.2.0] - 2026-05-26

### ⚠️ BREAKING

- **Tüm function slug ve API key prefix `opc_*` → `wcm_*`** — WooCommerce plugin'i yanlışlıkla OpenCart prefix kullanıyordu (35 yerde). Bayi aynı site'a hem OpenCart hem Woo plugin bağlarsa `opc_product_search` çakışıyordu. Şimdi `wcm_product_search`, `wcm_order_preview` … (10 fn) + Bearer key generator `wcm_` + Auth regex `/^wcm_[a-f0-9]{32,128}$/i`.
  - **Migration:** Mevcut kurulumlar için Dowaba paneli → Bundle Import yeniden çağrılmalı (eski `opc_*` function tanımları silinir, yeni `wcm_*` ile değiştirilir).

### Fixed

- **`wcm_order_preview` Gemini JSON Schema strict regression** — `items: {type: array}` ve `customer: {type: object}` boş tanımlıydı → Gemini "function declaration invalid" 400 reject → AI tüm tool listesini reddediyor → kullanıcıya silent "Şu an yanıt veremiyoruz" fallback. Birebir OpenCart 3'te yaşanan vakanın eşi (PLUGIN_DEV_GUIDE.md §3). Fix: nested `items.items.{product_id, quantity}` + `customer.properties.{phone, email, name, address, city}`.
- **Audit log lazy retention cleanup** — `purge_old()` metodu vardı ama `wp_schedule_event` ile cron'a bağlı değildi → audit tablosu sınırsız büyüme bug'ı. Şimdi `write()` her çağrıda 1/500 ihtimalle `dowaba_ai_audit_retention_days` (default 30) eski log'ları siler. Production disk-fill önlenir (WP cron disable edilse bile çalışır).

### Notes

- Backend (Dowaba ana repo) `BundleImportController::validateManifest` recursive Gemini JSON Schema check eklendi (2026-05-26). Yeni invalid manifest gönderildiğinde 422 ile import-time reject edilir.
- `UnifiedAIService::callGeminiWithRetry` 400 body parse → `schema_invalid` UserErrorRecorder banner. Plugin geliştiriciler artık debug için Laravel log + audit log birlikte kullanabilir.

## [0.1.0] - 2026-05-23

### Added — Initial release
- WordPress plugin (standalone, WooCommerce dependency)
- 10 AI functions via WP REST API (`/wp-json/dowaba/v1/`):
  - `opc_product_search`, `opc_product_detail`, `opc_product_compare`
  - `opc_stock_check`, `opc_category_list`
  - `opc_order_status`, `opc_customer_lookup`, `opc_cart_recover`
  - `opc_order_preview`, `opc_order_confirm` (2-step confirmed order create)
- Admin settings page (DoWaba AI menu, 5-step setup wizard)
- Bearer auth + SHA-256 hash + IP whitelist
- Scope guard (read/write toggle, write disabled by default)
- Order preview cache via WP Transients API (5-min TTL)
- Audit log table (`wp_dowaba_audit`, 30-day retention)
- WC API integration: `wc_get_products()`, `wc_create_order()`, `WC_Order::add_product()`
- Manifest endpoint for DoWaba Bundle Import
- Compatibility: WP 6.0+, WC 7.0+, PHP 8.0+
- Live tested: WP 6.7 + WC 10.7 + PHP 8.2 + MariaDB 11

### Canlı doğrulama (2026-05-23)
- ✅ Dowaba prod (site_id=76 "WooCommerce Test") bundle import → 10 fn auto_activate
- ✅ `opc_product_search` "iPhone" → 2 ürün (iPhone 15 Pro 64999 + iPhone 15 49999)
- ✅ `opc_order_preview` + `opc_order_confirm` → WC order #16 yaratıldı (64999 USD)
- ✅ Replay attack → 410 Gone (cache one-shot consume)
