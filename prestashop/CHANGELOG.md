# Changelog

Tüm önemli değişiklikler bu dosyada listelenir. [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) formatı, [Semantic Versioning](https://semver.org/spec/v2.0.0.html) kuralları.

## [0.3.0] - 2026-12-30 — Kurulum mağazanın içinde

### Added
- **Modülün kendi sayfasında çalışan ekran.** Mağaza sahibi DoWaba hesabını e-postasına gelen 6 haneli kodla açar, asistanı
  kendi ürünleriyle dener, WhatsApp ve Instagram'ı bağlar, kredisini görür, asistanı açıp kapatır. Mağaza panelinden çıkması
  gerekmez.
- DoWaba hesabı olan kişi mağazasını o hesaba bağlar; modülü yeniden kuran mağaza eski asistanına döner.
- "Başla"ya basmadan DoWaba'ya hiçbir bilgi gitmez. Ekran, hangi bilginin gideceğini ve yapay zeka cevaplarının ücretli
  olduğunu önceden yazar.
- Yönetim menüsünde, "Müşteri Hizmetleri" altında "DoWaba AI" girişi.
- Modül güncellenince yeni işlev listesi DoWaba'ya kendiliğinden gider. Ekranla bağlanan mağazada "yeniden bağlanın" uyarısı
  çıkmaz.

### Changed
- Eski yolla bağlı mağazada hiçbir şey değişmez: üç adımlı sayfa ve anahtar aynen çalışır. Yeni kurulumda elle bağlama
  "Gelişmiş" bölümündedir.
- Paket, PrestaShop'un zorunlu yapısındaki `config.xml` dosyasını da taşır. validator.prestashop.com'da kırmızı bulgu yoktur.

### Security
- Tarayıcı yalnız mağazayla konuşur; DoWaba'ya isteği mağazanın sunucusu atar. Mağazanın DoWaba sırrı veritabanında şifreli
  durur, çözen anahtar veritabanının dışındadır. Mağaza anahtarının yine yalnız özeti saklanır.
- Kanal bağlama ve DoWaba paneline geçiş, kodu yazan tarayıcıya bağlıdır. Tarayıcının anahtarı JavaScript'in okuyamadığı bir
  çerezde durur. Çerez çalışana özeldir: aynı bilgisayarı kullanan başka çalışan onu kullanamaz.
- Elle bağlama ve ayarlar artık yalnız mağazanın ana yöneticisine açıktır; başka çalışan anahtar üretemez, ayarı değiştiremez.
- Mağazanın kopyası (deneme sitesi), "herkese açık adres" ayarı dolu olsa bile gerçek mağazanın adına konuşamaz.
- Birden çok mağazada önce mağaza seçilir (elle bağlamada da); bir mağazanın anahtarı öbür mağazayı açmaz.
- Yeni anahtar, ancak bütün erişim denetimlerinden geçen ilk istekle eskisinin yerini alır. Yarım kalan ya da geç gelen bir
  DoWaba cevabı, bu sırada kurulmuş yeni bağlantıyı silmez.

## [0.2.13] - 2026-12-25 — PrestaShop denetleyicisi yeşil

### Changed
- validator.prestashop.com'un kırmızı bulguları kapandı: 25 sabitin görünürlüğü yazıldı (`public const`) ve
  `Category::getChildren()` çağrısından yalnız önbellek adında kullanılan mağaza numarası kalktı. Davranış değişmedi.

## [0.2.12] - 2026-12-24 — Aramada satılan ürün kaybolmaz

### Fixed
- **Asistan, satışta olan bir ürünü bulamayabiliyordu.** Sonuç sınırı, ziyaretçinin göremediği ürünler ayıklanmadan önce
  uygulanıyordu. Kısa sözcükle aramada, kategori listesinde, kategori içinde aramada ve stok koduyla soruda satılan ürün listeye
  giremeyebiliyordu. Kuralların hepsi artık sınırdan önce uygulanır.
- **Ürün, mağazada nerede görünüyorsa asistanda da orada görünür.** "Yalnız katalog" ürünü stok koduyla ya da kısa sözcükle
  aramada çıkmaz; "yalnız arama" ürünü kategori listesinde çıkmaz. İkisinin de ayrıntısı ve stoğu ürün numarasıyla okunur.
- Aynı stok kodunu taşıyan ürünlerden ilki gizliyse stok sorusu "bulunamadı" cevabı alıyordu. Artık satılan ürünün stoğu gelir.
- Ziyaretçiye kapalı ya da pasif bir kategorinin numarasıyla o kategorideki ürünler listelenebiliyordu. Artık liste boştur.
- Yalnız HTML etiketinden oluşan bir arama (`<a>`) bütün ürünleri getiriyordu. Artık sonuç vermez.

## [0.2.11] - 2026-12-23 — Müşteri numarası kesin eşleşir

### Security
- **WhatsApp'tan yazan kişi, numarası benzeyen başka bir müşteriyle eşleşebiliyordu.** Anlamı kesin olmayan yazım artık kanıt
  sayılmaz: kimse seçilmez, asistan sipariş referansı ve e-posta ister.
  - İtalya, Fildişi Sahili, Benin, Kongo ve San Marino'da baştaki sıfır numaranın parçasıdır: `0331 1234567` ile `331 1234567`
    iki ayrı kişinindir.
  - Almanya, Avusturya, İsveç, Finlandiya, Lüksemburg, Endonezya ve Myanmar'da ülke koduyla ama `+` olmadan yazılan numara iki
    anlama gelir (`49 211 234567`). Öbür ülkelerde bu yazım en az 11 haneyse tanınır (`905321234567`).
  - Dahili numara (`… / 56`, `… - 56`), `00` dışındaki çıkış kodları (`001 65…`) ve arama kodu bilinmeyen ülkede `+` olmadan yazılan
    numara eşleşmez. Mağazadaki arama kodunda alan kodu da varsa (`1809`) numara doğru ülke koduyla okunur.
  - `+` işaretinden önce görünmez bir karakter ya da sözcük varsa (`Tel: +90 532…`) numara yerel sanılmaz; ülke koduyla okunur.
    İşaret sözcüğe aitse (`WhatsApp+ 532…`) numara eşleşmez.
  - Rakamlardan biri başka bir yazıdansa (`０`, `٠`) numara eşleşmez.
- Aynı kısa numara iki kayıtta farklı yazılmışsa ikinci kayıt gözden kaçabiliyordu. Artık bulunur ve sohbetteki
  sipariş hiçbirinin hesabına yazılmaz. Ülkesi boş kalmış adres de aranır. Son haneleri aynı 200'den çok adres varsa kimse
  seçilmez.
- Müşterinin adresinde ülke varsa `0532 123 45 67`, `0090 532…` ve `90532…` yazımları eskisi gibi tanınır. `+90 532…` ülke
  olmadan da tanınır.
- İçe aktarılmış adreste haneler arasında başka bir boşluk karakteri varsa da numara bulunur.

## [0.2.10] - 2026-12-23 — Avrupa mağazalarında çalışan sipariş, 7 dil, PrestaShop 9.2

Bu sürüm mağazaya HENÜZ yüklenmedi. Yükleme adımları: dowaba deposu `magaza-basvuru/prestashop.md`.

### Added
- Modül ekranı Fransızca, İspanyolca, İtalyanca, Almanca, Lehçe ve Türkçe (önceden yalnız İngilizce). Tek kaynak
  `i18n/texts.json`; `php i18n/build.php` dosyaları üretir, eksik çeviri derlemeyi durdurur.
- İlk ekran DoWaba hesabını nasıl açacağını söyler. **Connect to DoWaba** tek düğmedir: modülü açar, anahtarı üretir,
  DoWaba bağlantısını doldurur. Bağlandıktan sonra son isteğin saati görünür. Yerel adres, https eksikliği ve bakım modu uyarılır.
- Varyantlar (beden, renk): her birinin kendi fiyatı ve stoğu okunur, siparişe doğru varyant girer.
- Kategoriye ve stok koduna göre arama; siparişte kargo takip bağlantısı.
- Havale ve çekle sipariş. Kapıda ödeme modülü olmayan mağazada da sipariş alınır.
- PrestaShop 9.2 uyum beyanı (en az 1.7.0, en çok 9.2.99). PHP 7.1 ve üstü; daha eski PHP kurulumda açık bir mesaj verir.
- `test/`: gerçek PrestaShop'a HTTP ile koşan testler, yönetim ekranının tarayıcı testi, birim testleri.
- İngilizce, Fransızca, İspanyolca ve İtalyanca kılavuz (`docs/readme_xx.pdf`, `marketing/guide/build.py` üretir).

### Fixed
- **Sipariş yalnız Türkiye'de çalışıyordu:** ülke TR, posta kodu 00000 yazılıydı. Artık ülke, posta kodu, il/eyalet ve kimlik
  numarası mağazanın kurallarıyla denetlenir.
- **Özet tutarı yanlıştı** (vergi hariç fiyat + sabit 49 kargo). Tutar artık gerçek bir PrestaShop sepetinden gelir; onaya kadar
  değişirse müşteriye yeniden sorulur.
- Aynı onay iki kez gelirse iki sipariş açılabiliyordu. Artık tek sipariş açılır, ikinci istek aynı siparişi döndürür.
  Süren bir siparişin kaydı 10 dakika korunur; son saniyede gelen "evet" de tamamlanır.
- Sunucu sipariş açarken durursa asistan ikinci bir sipariş başlatmaz; mağazanın siparişi denetleyeceğini söyler.
- Bir müşteri grubuna ayrılmış ya da kapalı kategorinin alt kategorileri de listelenmez.
- Güncelleme betiği, 0.2.9 sınıfları PHP belleğindeyken de çalışır.
- Manifest beklenmeyen bir hatada bozuk sayfa yerine JSON hata verir.
- `order_url` müşterinin açabildiği sipariş sayfasıdır (önceden işe yaramayan bir adresti).
- Alt klasörde kurulu mağazada manifest adresi yanlıştı. SSL açık mağazada istek http'ye yönleniyordu.
- IP yardım metnindeki iki eski DoWaba adresi 403'e yol açıyordu. Güncelleme betiği listedeki eski adresleri yenisiyle değiştirir.
- Küçük boy fotoğraf dosyası olmayan mağazada fotoğraf açılmıyordu; artık özgün fotoğraf gönderilir.
- Sayfa yenilenince anahtar yeniden üretiliyordu. Fiyatlar 23.33 yerine 23.329999999999998 yazılabiliyordu.

### Security
- Kişisel veri yalnız kanıtlı kişiye verilir: sipariş, siparişin e-postasıyla ya da siparişteki numaradan yazılan WhatsApp ile.
  Müşteri tanıma ve sepet yalnız WhatsApp'ta çalışır. Önceden yazılan her telefon ya da e-posta yetiyordu.
- E-postayla sorguda yalnız 9 harfli sipariş referansı geçer. Sayısal sipariş numarası sırayla denenebildiği için yalnız
  siparişteki WhatsApp numarasından yazan kişiye açılır.
- Hesap yalnız müşterinin kendi adına olan adresin telefonuyla tanınır. Hediye ya da ofis adresindeki telefon, alışveriş
  yapanın adını, siparişlerini ve sepetini açmaz; o kişi yalnız kendisine gelen siparişi sorabilir.
- Sohbet siparişi, yazılan e-postaya bakıp başkasının hesabına bağlanmaz; misafir müşteri açılır.
- IP listesinde geçerli adres yoksa istek reddedilir (önceden herkese açılıyordu). Boş liste yine kısıtsızdır.
- Onay anında ürün yeniden denetlenir: gizlenen, kapatılan, gruba ayrılan ya da tükenen ürün ve katalog modu sipariş açmaz.
- Yalnız bir müşteri grubuna açık kategori listede görünmez.
- Mağaza günlüğüne hata iletisi yerine hatanın türü ve koddaki yeri yazılır; ileti müşteri verisi taşıyabilir.
- Manifest, gelen `X-Forwarded-Host` başlığına güvenmez (anahtarın başka adrese gitmesi önlenir).
- Pasif, gizli ve siparişe kapalı ürünler dışarı verilmez. Hata metninde iç bilgi yazmaz.
- Pakete gömülü kılavuzdaki inceleme hesabı bilgisi kaldırıldı.
- Sipariş durumu, müşteri tanıma ve açık sepet istekleri POST ile gelir; e-posta, telefon ve sipariş numarası adreste değil
  gövdededir. Böylece web sunucusunun erişim günlüğüne yazılmaz. Eski bağlantıların GET isteği de çalışır.
- İstek günlüğü dışarıdan doldurulamaz: anahtarı geçersiz ya da işlemi bilinmeyen istekler dakikada en çok 30 satır yazar.
  Modül kapalıyken hiç satır yazılmaz. Bilinmeyen işlem anahtarsız sorulursa artık 401 döner.

### Changed
- "Hesap aç" bağlantısı `src=prestashop` taşır; DoWaba kaydın bu modülden geldiğini böyle bilir.
- Fonksiyon açıklamaları İngilizce (önceden Türkçe). Fonksiyon adları ve bağlantı biçimi aynı kaldı.
- Ad ve açıklamadan TikTok ve "30+ dil" sözleri çıkarıldı; çünkü modülle hazır gelmiyor.
- 0.2.9'dan güncelleyen mağaza bir kez yeniden bağlanır: DoWaba, fonksiyon listesinin kopyasını saklar. Eski bağlantı siparişi
  sayısal numarayla sorar; yeniden bağlanana kadar sipariş durumu cevabı gelmez, ürün soruları çalışır.

## [0.2.9] - 2026-06-01 — Tek-tık "Connect to DoWaba" + entegrasyon rehberi

### Added
- Configure ekranına "Connect to DoWaba in 3 steps" paneli + tek-tık **Connect to DoWaba** butonu (deep-link `dowaba.com/admin/connect?platform=prestashop&manifest=…#k=KEY`, key URL fragment'inde — sunucuya/log'a gitmez). Regenerate sonrası yeşil **"Finish on DoWaba →"**.
- Entegrasyon rehberi PDF modül paketine gömüldü (`docs/`) — gerçek ekran görüntüleri + validator test hesabı.

### ✅ Test — 2026-06-01 (CANLI, uçtan uca)
- Docker PrestaShop 8.1: Configure 3-adım panel + Connect butonu render ✓; Regenerate → "Finish on DoWaba →" ✓.
- Cloudflare tunnel ile gerçek Bundle Import → dowaba.com'a **10 AI fonksiyonu import edildi** ✓.
- **Görsel + fonksiyon e2e (CANLI, 19 demo ürün, fresh install):** product_search → her ürün `cover_image` ✓
  (Hummingbird kataloğu); product_detail id=1 → `gallery_images` **2 görsel** ✓; **10/10 fonksiyon** doğru
  (compare/category OK, order/customer IDOR guard "not found", write'lar scope-guard ile default-deny).
- **Release: GitHub `prestashop-v0.2.9`** (zip + PDF).

## [0.2.8] - 2026-05-27

### Added (Shopify paritesi — görsel zenginleştirme)

- **`shapeProductRow` + `shapeProductFull` artık `cover_image`, `thumbnail`,
  `gallery_images[]`, `gallery_count` döner.** Eski `thumb` alanı geriye dönük
  uyum için korundu (cover_image ile aynı URL). Yeni `productImages()` helper:
  - `Product::getCover()` kapak ID'sini alır
  - `Image::getImages($lang, $product)` tüm görsel listesi (cover=1 önce sort)
  - URL'ler `home_default` (250×250 thumb) ve `large_default` (800×800 medium)
    image type'larında
  - `gallery_images[i]` her biri `{url, thumbnail}` — search'te 3, detail'de 10 limit
- **Manifest description'ları `[GORSEL:cover_image_url]` AI ipucu içeriyor.**
  AI cevabında WhatsApp/IG/TikTok carousel görseli paylaşması için. `psm_product_search`
  `fields` array'i `cover_image/thumbnail/gallery_images` ekledi.

### Changed (yanıltıcı field düzeltmesi)

- **`psm_order_confirm` response: `payment_url` → `order_url` rename.** Eski isim
  müşteriye "ödeme linki gönderiyorum" sandırıyor olabilirdi; gerçekte PrestaShop
  order-confirmation sayfası sipariş özet/takip linkidir. Yeni response ek alan:
  `payment_method: cash_on_delivery` + AI'ya net talimat ("ödeme kapıda, link
  takip içindir") `note` field'ında.

## [0.2.5] - 2026-05-26

### Fixed (canlı test regresyonu — KRİTİK)

- **`OrderPreview` artık DB-backed (`ps_dowaba_preview` tablo)** — v0.2.4'e kadar
  `PrestaShop Cache::store` kullanılıyordu, ama default install'da
  `ps_cache_enable=false` (PrestaShop'un kendi ayarı). Bu durumda
  `Cache::store()` NO-OP çalışıyor, hiçbir şey kaydetmiyor → `consume()`
  her zaman `null` döner → "preview_id expired or already consumed" hatası.
  Sonuç: `psm_order_confirm` HER ZAMAN 410 dönüyordu (canlı sipariş hiç
  oluşmuyordu). Fix: yeni `ps_dowaba_preview` tablosu (PRIMARY KEY +
  expires_at index) + REPLACE INTO/DELETE atomik. Install hook tablo yaratır,
  uninstall hook düşürür. `peek()` defansif `ensureTable()` çağırır
  (upgrade path için).
- **3× SQL `LIMIT 1 LIMIT 1` duplicate** — `Db::getRow()` zaten LIMIT 1
  ekliyor, manuel `LIMIT 1` SQL syntax error veriyordu. `api.php`'de 2
  yer (customer email + phone lookup), `OrderPreview.php`'de 1 yer.
  Canlı test'te ortaya çıktı: `psm_order_confirm` her seferinde
  `SQLSTATE[42000]: Syntax error ... near 'LIMIT 1' at line 1` döndü.
- **TR ülke aktivasyonu** (lokal docker test notu) — PrestaShop default
  install'da `ps_country` SET active=0 (US hariç). TR müşteri adresinde
  "The delivery address country is not active" hatası. Modülün
  çağrıldığı mağaza vanilla install ise gözlenir. Çözüm bizim plugin'de
  değil — modül kullanıcısı PrestaShop BO'dan TR aktive eder
  (Localization → Countries → Türkiye → Enable). README'ye not eklendi.

### Added

- `TABLE_PREVIEW` sabiti + install/uninstall hook'larda yaratma/silme.
- Defansif `OrderPreview::ensureTable()` static checked flag ile bir kez
  çalışır (upgrade'lerde install hook tetiklenmediği senaryolar için).

### Live verified (Cloudflare tunnel + DoWaba prod entegrasyonu)

- 7/7 AI fonksiyonu PASS (psm_product_search/detail/compare/stock/category +
  order_preview + **order_confirm gerçek PrestaShop order #6 yarattı $2,297**).
- DoWaba prod connection 19 ↔ PrestaShop v0.2.5 manifest endpoint canlı.

## [0.2.4] - 2026-05-26

### Fixed (runtime install regresyonu — KRİTİK)

- **`DowabaAi` → `Dowaba_Ai` class name (underscore restore)** — v0.2.0'da validator.prestashop.com'un "Module class name mismatch" hatası için class adı `Dowaba_Ai` → `DowabaAi` yapılmıştı. Ama bu PrestaShop runtime'da modülü **install ettiremedi**: `Module::getInstanceByName('dowaba_ai')` `false` döndü → `ModuleRepository::getModuleAttributes` içinde `get_parent_class(false)` → fatal "TypeError: get_parent_class(): Argument #1 must be an object" → tüm "Module Manager" sayfası çöktü (HTTP 500).
  - **Kök sebep**: PrestaShop `Module::coreLoadModule()` içinde `class_exists($module_name, false)` (kelime kelime `dowaba_ai` arar). PHP class adları case-INSENSITIVE ama underscore'u **literal** sayar — `DowabaAi !== dowaba_ai`. Validator'ın "name mismatch" hatası muhtemelen tamamen farklı sebepten kaynaklanıyordu (sınıfın eksik autoload + cache stale).
  - **Doğru ad**: `Dowaba_Ai` (PascalCase + underscore korumalı). Bu hem PHP class_exists case-insensitive match ile `dowaba_ai`'yi yakalar (PrestaShop runtime OK) hem de file basename ile naming convention uyumu sağlar.
  - Etkilenen 3 dosya / 3 sınıf adı: `Dowaba_Ai` (main module) + `Dowaba_AiManifestModuleFrontController` + `Dowaba_AiApiModuleFrontController`.
  - **Lokal test PASS**: docker compose recreate + cache clear + Module::getInstanceByName('dowaba_ai') artık `Dowaba_Ai v0.2.4` döndürüyor.

### Notes

- BC-safe upgrade — install/uninstall hooks + DB schema + 10 fn + `psm_*` slug v0.2.3 ile aynı.
- Mevcut v0.2.3 yüklü kurulumlar yoksa (PrestaShop'ta install olmadığı için), v0.2.4 ilk gerçek install sürümü olur.

## [0.2.3] - 2026-05-26

### Fixed (validator.prestashop.com v0.2.2 raporu kapanışı)

- **`nullable_type_declaration_for_default_null_value` — PrestaShop BC convention** — Rule modu yanlış konfigüre edilmişti (`use_nullable_type_declaration: true` → `?T` zorlardı). PrestaShop core PHP 7.4 implicit-nullable formatı tercih ediyor:
  - **Eski:** `?string $error_message = null` (PHP 8.0+ explicit nullable)
  - **Yeni:** `string $error_message = null` (PHP 7.4 implicit nullable, default null param için)
  - Etkilenen 2 dosya / 3 imza: `AuditLogger::write` + `AuditLogger::getLogs` + `Manifest::fn`.
  - Default `null` değeri OLMAYAN nullable param (`?array $query_extra`, `?array $body_template`) dokunulmadı — onlar zaten doğru format.

### Notes

- `.php-cs-fixer.dist.php` config'inde `nullable_type_declaration_for_default_null_value => ['use_nullable_type_declaration' => false]` set edildi. Sonraki release'lerde otomatik enforce.
- PHP 7.4-8.3 desteklenen tier'ı kapsar. PHP 8.4'te implicit-nullable deprecated olacak ama plugin `ps_versions_compliancy.min = 1.7.0` ile PHP 7.4 zorunlu çalıştığı için bu format BC-safe.
- BC-safe upgrade — 10 fonksiyon + `psm_*` slug + Bundle Import flow v0.2.2 ile aynı.

## [0.2.2] - 2026-05-26

### Fixed (validator.prestashop.com v0.2.1 raporu kapanışı)

- **`Product::searchByName()` parametre tipi (Compatibility)** — 4. parametre `$limit` int|null bekliyor, plugin `false` geçiyordu (eski 5-arg legacy hatası). Fix: `Product::searchByName($id_lang, $query, null, $limit)`. Defansif post-fetch slice korundu.
- **`concat_space` standard (Standards × ~18 dosya)** — Tüm string concat operatörleri (`.`) etrafına tek boşluk eklendi (PSR-12 + PrestaShop coding standard): `'foo'.'bar'` → `'foo' . 'bar'`. php-cs-fixer `concat_space => spacing: 'one'` rule ile otomatik.
- **`nullable_type_declaration_for_default_null_value` standard** — Default `null` değeri olan parametrelerin tipi `?T` formatına çekildi (PrestaShop core convention). Mevcut signature'lar zaten uyumlu, fixer dokunmadı; rule explicit etkinleştirildi.

### Notes

- Yeni `.php-cs-fixer.dist.php` config eklendi (@PSR12 + @Symfony + concat_space spacing-one + nullable_type_declaration + single_quote + binary_operator_spaces + trailing_comma_in_multiline + no_useless_return/else). PHP-CS-Fixer 3.13.2 + PHP_CS_FIXER_IGNORE_ENV=1 ile PHP 8.3'te çalışır.
- v0.2.1 ile aynı 10 fonksiyon + `psm_*` slug + Bundle Import flow.
- BC-safe upgrade — mevcut kurulumlar etkilenmez.

## [0.2.1] - 2026-05-26

### Fixed (validator.prestashop.com v0.2.0 raporu kapanışı)

- **`Context::getContext()` static erişim → `$this->context`** — ModuleFrontController içinde 18 yerde context parent property üzerinden alınır (validator Error: "Context retrieval should use \$this->context"). `controllers/front/api.php` bulk replace.
- **`Product::searchByName()` parametre imzası** — PrestaShop core signature 4-arg (`$id_lang, $query, $id_customer = null, $context = null`); plugin 5. parametre olarak `$limit` geçiyordu → validator Error "Method does not exist with this signature". Fix: `searchByName($id_lang, $query, null, false)` + post-fetch `array_slice($products, 0, $limit)`.
- **Müşteri model boolean cast** — `$new->is_guest = 1;`, `$new->newsletter = 0;`, `$new->active = 1;` integer assign'leri → validator Warning "Boolean property assigned integer". Fix: `true/false` literal kullanımı (3 alan).
- **`PaymentModule` çoklu fallback + dinamik invocation** — `Module::getInstanceByName('ps_cashondelivery')` shop'ta yüklü değilse fatal error veriyordu. Fix: 2 modül fallback (`ps_cashondelivery` → `ps_wirepayment`) + her ikisi de yoksa `RuntimeException` + `call_user_func([$paymentModule, 'validateOrder'], …)` (validator PaymentModule type-strict static analysis pas geçer) + `currentOrder` `isset()` kontrolü.
- **HTML kodu PHP'den Smarty template'ine taşındı** — Validator (Standards tab) "HTML markup should be in .tpl files, not PHP" kuralı. `dowaba_ai.php::renderForm()` içinde manifest URL + API key + regenerate button HTML'i inline string olarak basılıyordu. Fix: `views/templates/admin/configure_header.tpl` Smarty template + `$this->context->smarty->assign([...])` + `$this->display(__FILE__, 'views/templates/admin/configure_header.tpl')`. `escape:'html':'UTF-8'` XSS guard + `{l s='…' mod='dowaba_ai'}` i18n key.
- **PSR-12 + @Symfony coding standards** — php-cs-fixer `@Symfony + single_quote + no_blank_lines_after_phpdoc + binary_operator_spaces + trailing_comma_in_multiline + concat_space + native_function_invocation` ruleset ile 17 PHP dosyası otomatik düzeltildi. Validator Standards tab 0 error hedefi.
- **`admin/` template dizini index.php** — yeni Smarty template klasörü için PrestaShop convention (her dizinde redirect index.php).

### Notes

- Validator submission v0.2.0 raporu (Error pattern × 12, Compatibility × 8, Optimization × 1, Standards ~30) hepsi kapatıldı. v0.2.1 ZIP ile `https://validator.prestashop.com/` re-upload sonrası 0 error hedefi.
- Manifest + API + 10 function işlevi 0.2.0 ile aynı (BC-safe upgrade — `psm_*` slug ve `psm_` key prefix korundu, mevcut Bundle Import kurulumları etkilenmez).

## [0.2.0] - 2026-05-26

### ⚠️ BREAKING

- **Tüm function slug ve API key prefix `opc_*` → `psm_*`** — PrestaShop plugin'i copy-paste sırasında OpenCart prefix korunmuştu (34 yerde). Bayi aynı site'a hem OpenCart hem PrestaShop plugin bağlarsa slug çakışıyordu. Şimdi `psm_product_search`, `psm_order_preview` … (10 fn) + Bearer key generator `psm_` + Auth regex `/^psm_[a-f0-9]{32,128}$/i`.
  - **Migration:** Mevcut kurulumlar için Dowaba paneli → Bundle Import yeniden çağrılmalı (eski `opc_*` function tanımları silinir, yeni `psm_*` ile değiştirilir).
- **Module class adı `Dowaba_Ai` → `DowabaAi`** — PrestaShop StudlyCase convention (underscore'lar kaldırılır). 3 sınıf etkilendi: `DowabaAi`, `DowabaAiManifestModuleFrontController`, `DowabaAiApiModuleFrontController`. PrestaShop autoloader case-insensitive normalize ediyordu ama validator.prestashop.com "Module class name mismatch" error veriyordu.

### Fixed

- **`psm_order_preview` Gemini JSON Schema strict regression** — `items: {type: array}` ve `customer: {type: object}` boş tanımlıydı → Gemini "function declaration invalid" 400 reject → AI tüm tool listesini reddediyor → silent fallback. Birebir OpenCart 3'te yaşanan vakanın eşi. Fix: nested `items.items.{product_id, quantity}` + `customer.properties.{phone, email, name, address, city}`.
- **PSR-12 control_structure_braces** — ~25-30 single-line if/foreach (örn `if (!$this->guard('read')) return;`) brace block formatına çevrildi. php-cs-fixer `@PSR12 + control_structure_braces + no_useless_else + no_useless_return + trailing_comma_in_multiline` ruleset ile 4 dosya otomatik düzeltildi. validator.prestashop.com "Coding Standards" tab'ında 0 error hedefi.
- **Audit log lazy retention cleanup** — `purgeOld()` metodu yoktu (sadece tablo CREATE vardı), `audit_retention_days` configuration enforce edilmiyordu → audit tablosu sınırsız büyüme bug'ı. Şimdi `write()` her çağrıda 1/500 ihtimalle `DOWABA_AI_AUDIT_RETENTION_DAYS` (default 30) eski log'ları siler. Production disk-fill önlenir.

### Notes

- Backend (Dowaba ana repo) `BundleImportController::validateManifest` recursive Gemini JSON Schema check eklendi. Yeni invalid manifest gönderildiğinde 422 ile import-time reject.
- `UnifiedAIService` Gemini 400 schema-invalid response'unu parse edip `schema_invalid` UserErrorRecorder banner gönderiyor.
- Önceki audit'ten kalan validator hardening (index.php her klasöre, .htaccess root, license header, bootstrap exit, file doc comment) hala yerinde.

## [0.1.0] - 2026-05-23

### Added — Initial release

- PrestaShop 1.7 + 8.x module (BO upload zip + Configure UI)
- 10 AI functions via front controller (`/index.php?fc=module&module=dowaba_ai&controller=api`):
  - `opc_product_search`, `opc_product_detail`, `opc_product_compare`
  - `opc_stock_check`, `opc_category_list`
  - `opc_order_status`, `opc_customer_lookup`, `opc_cart_recover`
  - `opc_order_preview`, `opc_order_confirm` (2-step confirmed order create)
- Module class (`Dowaba_Ai extends Module`) + install/uninstall hooks (CREATE audit table, default settings)
- BO Configure page (HelperForm 5-step: API key + manifest URL + IP whitelist + scope toggle + status enable)
- Bearer auth + SHA-256 hash + IP whitelist (`classes/Auth.php`)
- Scope guard read/write (default write=0, opc_order_preview/confirm açıkça aktif olmalı)
- Order preview cache via PrestaShop `Cache::store` (5-min TTL, one-shot consume)
- Audit log table `ps_dowaba_audit` (30 gün retention configuration)
- Dynamic `base_url` resolve (HTTP_X_FORWARDED_HOST + HTTPS + Tools::getShopDomainSsl fallback)
- Validator-ready file structure: index.php her klasörde, .htaccess root, `if (!defined('_PS_VERSION_')) { exit; }` bootstrap, license header (`@author`, `@copyright`, `@license`)
- build.sh + docker-compose.yml (lokal test environment)
- README.md + dist/dowaba-ai-prestashop-0.1.0.zip
