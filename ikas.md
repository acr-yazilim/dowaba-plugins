# İkas Entegrasyonu: Tek Otorite Doküman

> **Durum (23.12.2026):** Kod v0.2.0 hazır, dowaba deposunun yayınını bekliyor. O güne kadar canlıda v0.1 var ve hiç bağlı
> mağaza yok.
> İki bağlanma yolu: **Özel Uygulama anahtarı** (her mağazada çalışır, onay istemez) ve **ikas onayı / OAuth**
> (DoWaba uygulaması ikas iş ortağı panelinde tanımlanınca açılır).
> ikas barındırılan bir platformdur; mağazaya **dosya yüklenmez**. Bütün kod DoWaba backend'indedir.
> Liste metni: [ikas/APP_LISTING.md](./ikas/APP_LISTING.md) ·
> Panel çevirileri: [ikas/panel-i18n.json](./ikas/panel-i18n.json)

## 1. İki uygulama modeli

| | **Özel Uygulama (Private App)** | **Mağaza Uygulaması (Admin App)** |
|---|---|---|
| Yetki | `client_credentials` | `authorization_code` + `refresh_token` (her yenilemede değişir) |
| Kim açar | Mağaza sahibi: Uygulamalar → Uygulamalarım → Özel Uygulamalar'a Git → Standart Uygulama | DoWaba, iş ortağı panelinde |
| ikas onayı | Gerekmez | "Herkese açık" yayında gerekir, "Gizli" yayında gerekmez |
| Client Secret | Bir kez gösterilir | İş ortağı panelinde |

- **Yetkilendirme:** `https://{store}.myikas.com/api/admin/oauth/authorize` (v0.1'deki `/admin/oauth/authorize` 404 döner)
- **Token:** `https://{store}.myikas.com/api/admin/oauth/token`
- **GraphQL:** `https://api.myikas.com/api/v2/admin/graphql`
- **İzinler** (virgülle ayrılır): `read_products,read_orders,read_customers`. v2'de stok okumak için `read_products` yeter.
- **Sınır:** 10 saniyede 50 istek. Bir saatte isteklerin %25'inden fazlası hatalıysa ikas uygulamayı bir saat engeller;
  bu yüzden sorgular yayından önce şemaya karşı doğrulanır.

## 2. DoWaba kodu (dowaba deposu, `backend/`)

| Katman | Dosya |
|---|---|
| Model | `app/Models/IkasConnection.php` (anahtarlar şifreli, site başına bir satır, `missingScopes()`) |
| Yetki | `app/Services/IkasOAuthService.php` (`ensureFresh()` iki modeli de yeniler; yalnız 400/401/403 bağlantıyı `expired` yapar, geçici kesinti yapmaz) |
| Sorgular | `app/Services/IkasGraphQLService.php` |
| Uçlar | `IkasOAuthController` (start, quickConnect, callback, install, index, destroy) · `IkasManifestController` · `IkasProxyController` |
| Panel | `admin/src/views/integrations/SiteIkasIntegrationView.vue`, `admin/src/views/ConnectIkasStoreView.vue`, `admin/src/utils/ikasStore.js` |
| Test | `IkasGraphQLServiceTest`, `IkasConnectTest`, `IkasBotFunctionsTest`, `tests/Concerns/FakesIkas.php` |

**Mağaza sahibinin yolu:** `/connect/ikas?store=magazam` (ikas'ın Kurulum Adresi buraya getirir) → hesap yoksa kayıt →
tek sitesi varsa doğrudan ikas ekranı → anahtar ya da ikas onayı → fonksiyonlar kendiliğinden yüklenir → ekran kalan iki
adımı gösterir (yapay zekayı aç, kanal bağla).

## 3. Bot fonksiyonları (10 adet, hepsi okuma)

| Fonksiyon | Ne döner |
|---|---|
| `ikas_product_search`, `ikas_product_detail`, `ikas_product_compare` | Ürün, fiyat, seçenek, stok, görsel, ürün sayfası bağlantısı |
| `ikas_stock_check`, `ikas_category_list` | Seçenek seçenek stok; kategoriler |
| `ikas_order_status` | Sipariş ve kargo durumu; e-posta ya da telefon siparişle eşleşmezse bilgi vermez |
| `ikas_customer_lookup` | Yalnız WhatsApp'ta, yazan numaranın KENDİ son 5 siparişi |
| `ikas_cart_recover` | Ürün sayfası bağlantıları (sepete ekleme bağlantısı değil) |
| `ikas_order_preview` | Ürün toplamı. Kargo ve ödenecek tutar boş döner, bot tutar söylemez |
| `ikas_order_confirm` | Satın alma bağlantıları ve "Sipariş OLUŞTURULMADI" metni |

⚠️ **Sipariş neden açılmıyor:** `createOrderWithTransactions` ödemesi alınmış siparişi satış kanalı uygulamasından yazar
(https://builders.ikas.com/docs/admin-api/orders). Bot ödeme almaz; bu mutation'la sipariş açmak mağazaya ödenmemiş
siparişi ödenmiş gibi yazar. Sipariş müşterinin mağazada ödemesiyle oluşur.

## 4. Sorgu doğrulama

v0.1'in 8 sorgusundan 4'ü ikas'ın canlı şemasına uymuyordu ve her çağrıda hata verecekti. v0.2 sorgularının hepsi
23.12.2026'da canlı v2 şemasına karşı doğrulandı. Sorgu değişince şema yeniden okunup doğrulama tekrarlanır.

## 5. Açık işler

1. Gerçek ikas mağazasında uçtan uca deneme. Bugüne kadar hiç yapılmadı; testler sahte yanıtla koşar.
   Özellikle ölçülecekler: `listStorefront` üç izinle okunuyor mu, webhook gövdesinde `signature` geliyor mu.
2. İş ortağı başvurusunun sonucu ve yayın: dowaba deposu `magaza-basvuru/ikas.md`.
3. Bağlantı `expired` olunca mağaza sahibi yalnız panelde görür; e-posta ya da bildirim gitmez.

## 6. Kaynaklar

- https://builders.ikas.com/docs/app-development/private-app
- https://builders.ikas.com/docs/app-development/admin-app/build-publish
- https://builders.ikas.com/docs/admin-api
- dowaba: `order-notifications.md` (sipariş webhook'u)
