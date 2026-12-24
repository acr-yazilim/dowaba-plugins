# Changelog

Tüm önemli değişiklikler bu dosyada listelenir. [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) formatı, [Semantic Versioning](https://semver.org/spec/v2.0.0.html) kuralları.

## [0.1.5] - 2026-12-24 — Tek düğmeyle bağlanma, aramada yalnız satılan ürünler

**Güncelleme adımı:** `bin/magento setup:upgrade` ve `bin/magento setup:di:compile`. Manifesti yeniden içe aktarmak gerekmez
(0.1.3 ve öncesinden geliyorsanız gerekir).

### Added
- **"Connect to DoWaba" düğmesi:** anahtarı üretir, modülü ve okuma iznini açar, DoWaba'yı yeni sekmede formu doldurulmuş olarak açar.
  Sipariş iznine dokunmaz. Anahtar adresin `#` bölümünde gider; tarayıcı bu bölümü sunucuya göndermez. Anahtar zaten varsa ekran,
  eskisinin geçersiz olacağını söyler ve onay ister.
- Yerel adreste, https olmayan ya da Base URL'si yazılmamış mağazada düğme yerine ne yapılacağı yazar. Kopyalayıp yapıştırarak bağlama
  aynı ekranda kalır.

### Fixed
- **Arama, mağazada satılmayan ürünleri de veriyordu:** kendi sayfası olmayan beden ve renk ürünlerini, yalnız başka web sitesinde satılan
  ürünleri. Arama artık yalnız bu web sitesinin açık ve sayfası olan ürünlerini verir.
- **Kapalı ürünün ve başka web sitesinin ürününün ayrıntısı, karşılaştırması ve stoğu veriliyordu.** Yanıt artık 404 `product_not_found`.
  Sipariş özeti de aynı kuralı kullanır (kapalı ürün önceden 409 `not_available` alıyordu).
- **Bir bedenin ya da rengin kodu arandığında kendi sayfası olmayan o ürün çıkıyordu.** Artık bedenin seçildiği ana ürün çıkar. Bedenin
  stoğu koduyla sorulabilir.
- **Aramadaki `_` ve `%` "herhangi bir harf" sayılıyordu:** `AB_12` araması `ABC12` ürününü de buluyordu. Artık yazıldığı gibi aranır.
- Sayfa içi betiği yasaklayan mağazada (sıkı CSP) ayar ekranının düğmeleri de çalışır.

### Changed
- Elle anahtar yenileme de, eski anahtar varsa onay ister.

### Test
- Magento 2.4.7 (MSI 1.2.7) ve 2.4.8 (MSI 1.2.8), PHP 8.3: `product_test.py` 389,
  `shop_test.py` 360, `unit_test.php` 252 denetim. Ayar ekranı Chromium (telefon genişliği) ve WebKit'te tıklanarak denendi (`browser.mjs`).

## [0.1.4] - 2026-12-24 — Doğru fiyat ve gerçek stok

**Güncelleme adımı:** `bin/magento setup:upgrade`, `bin/magento setup:di:compile`, sonra DoWaba panelinde manifesti yeniden içe aktarın.

### Fixed
- **Başka para birimi gösteren mağazada fiyatın kodu yanlıştı:** 100 TL'lik ürün "100 USD" diye bildiriliyordu. Fiyat artık çevrilmiş
  tutardır. Kuru yazılmamış para biriminde fiyat, mağazanın temel para birimiyle verilir.
- **Süresi bitmiş ya da başlamamış indirim geçerli sayılıyordu; katalog fiyat kuralının indirimi hiç görünmüyordu.** Fiyatı artık
  Magento'nun kendi hesabı verir; tarihli indirim ve katalog kuralı girer. İndirim yoksa `original_price` boştur.
- **Vergiyi sonradan ekleyen mağazada ürün fiyatı vergisiz, sipariş özeti vergiliydi.** İkisi de artık vergi dahildir. Sitesinde vergisiz
  fiyat gösteren mağazada yanıt o fiyatı da verir (`price_without_tax`).
- **Bedeni ya da rengi seçilen ürünün fiyatı 0 görünüyordu.** Yanıt artık en ucuz seçeneğin fiyatını verir ve bunu söyler
  (`price_from`). Seçmesi zorunlu ek seçeneği olan ürün de böyle bildirilir. Bütün seçenekleri tükenmiş ürünün fiyatı 0 değil, boştur.
- **Çok depolu mağazada (MSI) yalnız varsayılan depo sayılıyor, henüz gönderilmemiş siparişler düşülmüyordu.** Stok artık web sitesinin
  bütün depolarının toplamıdır ve bekleyen siparişler düşülür. Satışta olup adedi tutulmayan ya da ön siparişle satılan üründe `stock` boş,
  `in_stock` doğrudur; teslim günü verilmez. Bu modüllerin olmadığı mağazada stok eskisi gibi okunur.
- **E-postasız siparişte Magento, modülün yazdığı adrese (`...@no-email.invalid`) e-posta göndermeye çalışıyordu.** Bu adrese artık
  sipariş, fatura ve kargo e-postası gitmez. Mağaza sahibine giden kopya gitmeye devam eder.
- **Misafir alışverişi kapalı mağazada sohbetten sipariş açılabiliyordu.** Asistan artık özet vermez; müşteriye ürün bağlantısını verir
  ve sitede hesabıyla sipariş vermesini söyler. Hesap isteyen indirilebilir ürünler için de aynısı geçerlidir.

### Changed
- Fonksiyon açıklamaları yapay zekaya yeni alanların anlamını söyler ("...den başlayan fiyat", "stokta, adedi bilinmiyor").

### Bilinen sınırlar
- Sitesinde vergisiz fiyat gösteren mağazada, kendi vergi sınıfı olmayan ürünün (paket ve grup ürünü) fiyatı vergisiz verilir.
- Çok depo modülleri olmayan mağazada stok yalnız adede bakar. Adedi tutulmayan ürün (ör. beden seçilen ya da ön siparişle satılan)
  stokta yok görünür. Elle "stokta yok" yapılmış ama adedi olan ürün stokta görünür.
- Ürün fiyatındaki vergi mağazanın varsayılan ülkesine göredir. Müşteri başka ülkedeyse sipariş özetindeki fiyat onun vergisiyle hesaplanır.
- Sabit ürün vergisi (FPT) kullanan mağazada denenmedi.
- E-postasız siparişin ekranında Magento "müşteriye e-posta gönderildi" yazabilir; e-posta gitmez.

### Test
- Magento 2.4.7 (MSI 1.2.7) ve 2.4.8 (MSI 1.2.8), PHP 8.3: `test/product_test.py` 313 denetim, `test/shop_test.py` 347 denetim,
  `test/e2e.sh` 7 denetim. Çok depo modülleri kapalı 2.4.7'de ürün testi 254 denetim. `test/unit_test.php` 173 denetim.

## [0.1.3] - 2026-12-23 — Sipariş mağazanın kendi sepetinden

**Güncelleme adımı:** `bin/magento setup:upgrade` (yeni tablo: `dowaba_ai_preview`), `bin/magento setup:di:compile`, sonra DoWaba
panelinde manifesti yeniden içe aktarın.

### Security
- **Manifestteki mağaza adresi isteğin `Host` ve `X-Forwarded-Host` başlığından okunuyordu.** Başlığa başka bir adres yazan kişi,
  anahtarın o adrese gönderilmesine yol açabilirdi. Adres artık yalnız mağazanın ayarlarından gelir. Base URL'si yazılmamış
  (`{{base_url}}`) mağazada manifest adres vermez ve ne yapılacağını söyler. Manifest önbelleğe alınmaz.
- **API anahtarı bir bağlantıya tıklatılarak (GET) yenilenebiliyordu.** Artık yalnız POST ve form anahtarı kabul edilir. Yeni anahtarı
  taşıyan yanıt önbelleğe alınmaz.
- Anahtarsız istekler denetim günlüğünü sınırsız dolduramaz: dakikada en çok 30 satır yazılır, modül kapalıyken hiç yazılmaz. Anahtar,
  isteğin geri kalanından önce denetlenir.
- **Telefon karşılaştırması bazı yazımlarda başka kişinin numarasını kabul edebiliyordu:** başka yazının rakamları (`０`, `٠`) atılıyor,
  ` - 56` ya da yeni satırdaki dahili numara asıl numaraya ekleniyordu. Bu yazımlar artık kanıt sayılmaz. Fildişi Sahili, Kongo, Benin
  ve San Marino numaralarında baştaki sıfır korunur.
- İzinli IP listesi adresleri yazılışa göre değil değere göre karşılaştırır. IPv6 adresinin başka yazımı artık reddedilmez.
- Onay bekleyen özetteki ad, telefon ve adres; sipariş açılınca silinir. Onaylanmayan özetleri Magento'nun
  zamanlayıcısı saatte bir siler.
- DoWaba'nın istekleri artık ziyaretçi sayılmaz; anahtarsız istek `customer_visitor` tablosuna satır yazamaz.
- Mağazanın iç hatası (dosya yolu, veritabanı) asistana gitmez; yalnız müşteri için yazılmış ret nedeni gider. Addaki `{{...}}`
  yazımı silinir: eski Magento sürümleri bunu sipariş e-postasında komut olarak çalıştırıyordu.

### Fixed
- **Sipariş özeti 49 TL sabit kargo yazıyordu, adres Türkiye ve 34000 oluyordu; açılan siparişin toplamı farklıydı.** Özet artık gerçek
  Magento sepetinden gelir: vergi, kargo, indirim, para birimi, en az sipariş tutarı ve satış yapılan ülkeler mağazanın ayarlarıdır.
- **Aynı onay aynı anda iki kez gelirse iki sipariş açılabiliyordu.** Onayı artık tek istek alır. Yinelenen onay aynı siparişi döndürür.
- Özetten sonra toplam, para birimi ya da kargo yöntemi değiştiyse sipariş açılmaz; müşteriye yeni özet sorulur. Seçilen ödeme yöntemine bağlı
  indirim, ek ücret ve ücretsiz kargo da toplama girer. Yeni toplam o ödeme yönteminin sınırı dışındaysa başka yöntem önerilir.
- Siparişte müşterinin adı görünür; önceden "Guest" yazıyordu.
- Magento 2.4.8'in kabul etmediği ad ya da şehir yazımı (ör. ayraç) özette bildirilir; müşteri onay verdikten sonra değil.
- Eksik adres alanlarını mağazanın kuralları belirler ve yanıt adlarını yazar. Seçenek isteyen ürün için ürün sayfası verilir.
- Sipariş kaydedildikten sonra başka bir modül hata verirse sipariş "açılmadı" diye bildirilmez.
- Yanıttaki uydurma ödeme bağlantısı kaldırıldı. Yanıt, seçilen ödeme yönteminin mağazadaki açıklamasını verir.

### Added
- Ödeme yöntemi seçimi: kapıda ödeme, havale ve çek; yalnız mağazada açık olanlar. Hiçbiri açık değilse müşteri siteye yönlendirilir.
- Müşteri bilgisine posta kodu, eyalet ve ülke eklendi.

### Bilinen sınırlar (0.1.4'te giderildi)
- Ürün araması fiyatı mağazanın temel para biriminde verir; sipariş özeti görüntüleme para birimiyle hesaplar.
- Birden çok depo (MSI) kullanan mağazada stok sorgusu yalnız varsayılan stoğu gösterir. Sipariş sırasında Magento gerçek stoğu denetler.

### Removed
- Kullanılmayan kod: `ScopeGuard::FUNCTION_SCOPES`, `ScopeGuard::scopeForFunction()`, `stockQty()` işlevinin `$sku` parametresi.

### Test
- Magento 2.4.7 (MySQL 8.0) ve 2.4.8 (MySQL 8.4), PHP 8.3: `test/shop_test.py` 311 denetim, `test/e2e.sh` 7 denetim.
  `test/unit_test.php` 163 denetim. Yönetim ekranı Safari (WebKit) ve Chromium'da denendi.

## [0.1.2] - 2026-12-23 — Müşteri verisi yalnız kanıtlı kişiye

**Güncelleme adımı:** `bin/magento setup:upgrade`, sonra DoWaba panelinde manifesti yeniden içe aktarın. Eski fonksiyon tanımları
anahtarı ve kişisel veriyi istek adresinde gönderir; bu sürüm onları okumaz.

### Security
- **Müşteri sorgusu, sohbette yazılan her telefon ve e-posta ile kayıt açıyordu.** Artık müşteri kaydı yalnız WhatsApp'ta, gönderenin
  kanıtlanmış numarasıyla açılır. Numarayı DoWaba doldurur, yapay zeka yazamaz.
- Numara ülke koduyla birlikte tam karşılaştırılır; iki anlama gelebilen yazım kanıt sayılmaz. Hediye gönderilen kişinin numarası,
  kapalı hesap ve başka web sitesinin hesabı kayıt açmaz. İki hesapta aynı numara varsa hiçbiri seçilmez.
- Yanıtta yalnız ad, kayıt tarihi ve son 5 sipariş bulunur. E-posta, telefon, soyad ve müşteri numarası gönderilmez.
- Sipariş durumu, sipariş numarası ve e-postayı birlikte ister. Yanlış e-posta ile bilinmeyen numara aynı yanıtı alır. Müşterinin
  görmediği iç kayıt numarası (`entity_id`) artık sipariş numarası yerine geçmez.
- E-postasız siparişlerin hepsi aynı adresi (`guest@dowaba.local`) alıyordu; bu adresle siparişler okunabiliyordu. Artık her siparişe
  tahmin edilemeyen ayrı bir adres yazılır ve modülün yazdığı adresler sipariş açmaz.
- Kişisel veri yalnız istek gövdesinde, anahtar yalnız başlıkta (`Authorization` ve `X-Dowaba-Key`) gider. Web sunucusu istek
  adreslerini günlüğe yazdığı için adresteki anahtar ve kişisel alanlar okunmaz.
- Yanıtlar önbelleğe alınmaz (`no-store`). Hata yanıtı ve günlük, veritabanı sorgusunu ve telefon numarasını içermez.

### Fixed
- **0.1.0 ve 0.1.1 paketlerinde `Model/Config.php` eksikti, modül çalışmıyordu.** Dosya eklendi; `build.sh` artık eksik dosyada durur.
- Kayıtlı sepet uydurma bir bağlantı veriyordu. Artık müşterinin sepetindeki gerçek ürünleri ve giriş sayfasının bağlantısını verir.
- Aynı Magento'nun iki mağazasında aynı numaralı sipariş varsa doğru sipariş bulunur.

### Added
- Testler: `test/unit_test.php` (Magento gerekmez) ve `test/shop_test.py` (gerçek Magento'ya HTTP ile). `docker/setup.sh` test mağazasını kurar.

### Test
- Magento 2.4.7 (MySQL 8.0) ve 2.4.8 (MySQL 8.4), PHP 8.3: `test/shop_test.py` 152 denetim. `test/unit_test.php` 124 denetim.

## [0.1.1] - 2026-06-01 — Galeri doğrulandı + Tek-tık "Connect to DoWaba"

### Added
- `settings.phtml` Step 2'ye **"Connect to DoWaba →"** butonu → `dowaba.com/admin/connect?platform=magento&manifest=…` (`escapeUrl` + `rawurlencode`; Block/composer'a dokunulmadı).

### ✅ Test — 2026-06-01 (CANLI)
- Magento **2.4.7** sıfırdan kuruldu (public GitHub source + MySQL/OpenSearch Docker + `php -S localhost:8087`, runbook ile); modül `app/code/Dowaba/AiConnector` enable + setup:upgrade.
- Gerçek Magento admin **"Dowaba AI — Setup & Settings"** sayfası: **"Connect to DoWaba" butonu render oluyor** ✓; href doğrulandı: `dowaba.com/admin/connect?platform=magento&manifest=<…/dowaba_ai/manifest>` ✓; manifest input dolu ✓.
- **Yayınlandı:** `magento-v0.1.1` (2026-06-01).

## [0.1.0] - 2026-05-30

### Added — İlk sürüm (OpenCart plugin'inden port)

- **`Dowaba_AiConnector` Magento 2 modülü** — Open Source & Adobe Commerce 2.4.4–2.4.7, PHP 8.1/8.2/8.3.
- **Public manifest endpoint** — `GET /dowaba_ai/manifest`, tunnel/proxy-aware dinamik `base_url` resolve
  (X-Forwarded-Host → HTTP_HOST → store base URL), admin override desteği.
- **10 AI function** (`mgm_*` slug prefix) — `Controller\Api\Index` tek `?action=` dispatcher + `Model\Api\Dispatcher`:
  - **read (8):** product_search (collection LIKE name/sku), product_detail (+ visible-on-front attributes),
    product_compare (common vs differences), stock_check (StockRegistry), category_list (root=level 2),
    order_status (increment_id/entity_id + email match — IDOR guard), customer_lookup (email + phone via
    customer_address_entity, son 5 sipariş), cart_recover.
  - **write (2):** order_preview (stok kontrolü + total + preview cache 5dk TTL) → order_confirm
    (Quote → guest order, Check/Money Order + Flat Rate, one-shot consume).
- **Güvenlik katmanı:**
  - `Model\Auth` — Bearer `mgm_` + sha256 `hash_equals`, IP whitelist, Authorization header strip fallback
    (`?token=` query), `api_key_last_used` direct-DB touch (config cache flush YOK).
  - `Model\ScopeGuard` — read default ON / write default OFF (prompt-injection guard).
  - `Model\OrderPreview` — Magento cache + JSON serializer, defensive `_preview_id` replay check.
  - `Controller\Api\Index` `CsrfAwareActionInterface` ile CSRF bypass (machine-to-machine, Bearer korumalı).
- **Audit log** — declarative `etc/db_schema.xml` (`dowaba_ai_audit`), lazy 1/500 retention purge (default 30 gün),
  24h per-function stats, admin "Audit Log" paneli.
- **Admin setup wizard** — top-level "Dowaba AI" menü → 5 adım (API key üret / manifest URL / aktivasyon+scope /
  IP whitelist / bağlantı testi) + audit log feed. AJAX: regeneratekey, testconnection, auditlog.
  Config `core_config_data` (`dowaba_ai/*`), Writer + tek config-cache flush.
- **Paketleme** — `build.sh` (PHP syntax + xmllint + version sync) → app/code zip + Marketplace package zip.
- **i18n** — tr_TR + en_US.
- **Docker** — bitnami Magento + MariaDB + OpenSearch lokal test ortamı.

### Notes

- **OpenCart paritesi:** 10 function, Bearer/scope/audit/preview pattern, manifest formatı birebir korundu.
  Magento-spesifik: ScopeConfig/Writer config storage, declarative schema, Quote-tabanlı guest order,
  clean URL routing (`/dowaba_ai/api` — OpenCart'taki dot/pipe routing bug'ı yok).
- **Bilinen sınırlar (v0.1):** order_confirm yalnızca **simple product** destekler (configurable/bundle Faz 2);
  shipping flat-rate, payment Check/Money Order (offline) — gerçek ödeme entegrasyonu Faz 2; cart_recover link
  üretir ama auto-login token henüz DB'ye bind edilmedi.
- **Yerel doğrulama:** PHP 8.3 syntax OK (tüm dosyalar), xmllint XML well-formed, manifest strict JSON Schema
  (array→items, object→properties) + mgm_ prefix + token fallback otomatik test PASS.
- **Canlı e2e doğrulama (2026-05-30, Magento 2.4.7 + PHP 8.3 + MySQL 8 + OpenSearch 2.12, GitHub-source kurulum):**
  `setup:upgrade` `dowaba_ai_audit` tablosunu declarative schema ile oluşturdu (kolonlar birebir). Manifest 200
  (10 fn, dinamik base_url, strict schema). Auth 401 (token yok) / 400 (geçersiz action). product_search/detail/
  stock/compare 200 gerçek ürünlerle. **Write flow: order_preview → order_confirm → gerçek sipariş `#000000001`
  (Quote API, checkmo+flatrate), stok 25→23 düştü.** Replay → 410, order_status yanlış email → 404 (IDOR guard).
  Audit log her çağrıyı DB'ye yazdı. `test/e2e.sh` **7/0 PASS**. Doğrulanan davranış: product_search mağazanın
  `show_out_of_stock` ayarına saygı duyar (storefront ile tutarlı). Runbook: [docker/README.md](./docker/README.md).
  Sıradaki: Dowaba prod → Bundle Import canlı entegrasyon (Cloudflare tunnel).

## product_detail galeri (v0.1.1'de yayınlandı) + sonraki planlar

### Added (0.1.1)
- **product_detail çoklu-görsel galeri (OpenCart paritesi)** — `Dispatcher::shapeGallery()`
  `getMediaGalleryImages()` ile ürünün tüm görsellerini `gallery[]` (`{thumb, image}`) + `gallery_count`
  olarak döner. `getUrl()` öncelikli, boşsa `file` path'inden media base ile kurar. Best-effort try/catch
  (galeri okunamazsa detay yine döner).

### ✅ Test — 2026-06-01 (CANLI, galeri doğrulandı)
- Magento 2.4.7 (localhost:8087) — görselli test ürünü seed edildi (`dowaba-test-phone`: 1 kapak + 2 galeri;
  `addImageToMediaGallery` → media_gallery 3 kayıt + image/small_image/thumbnail rolleri).
- **product_search** → kapak `thumb`/`image` döndü ✓ (`/media/catalog/product/d/w/dwb_cover_1.jpg`).
- **product_detail** → `gallery_count: 3` + 3 görsel URL'i ✓ (önceki "Test bekliyor" maddesi **doğrulandı**).
- **10/10 fonksiyon** doğru: read'ler OK, product_compare 2-3 id validasyonu, order/customer IDOR guard
  "not found", write'lar scope-guard ile bloklu (default-deny). (order_preview→confirm gerçek sipariş akışı
  `[0.1.0]` notunda zaten `#000000001` ile kanıtlanmıştı.)
- OpenCart'taki Proxy/`method_exists` galeri bug'ı Magento'da **YOK** — `getMediaGalleryImages()` doğrudan
  ürün nesnesinden çağrılır (proxy katmanı yok). **`magento-v0.1.1` yayınlandı.**

### Planlanan
- order_confirm configurable/bundle product desteği
- Gerçek shipping/payment method seçimi (admin config)
- Görsel resize (thumb 200×200 / image 600×600 — şu an orijinal boy)
- cart_recover auto-login token DB bind
- Marketplace submission (Adobe Commerce Marketplace)
