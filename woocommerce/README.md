# DoWaba AI Chatbot for WooCommerce

WooCommerce mağazasını [DoWaba](https://dowaba.com)'ya bağlayan WordPress eklentisi. Yapay zeka botu WhatsApp, Instagram,
Messenger, Telegram, e-posta ve web sitesi sohbetinde müşterinin sorusunu mağazanın güncel ürünü, fiyatı ve stoğuyla
cevaplar. İzin verirseniz müşteri onaylayınca sipariş oluşturur ve ödeme bağlantısı gönderir.

*English: WordPress plugin that connects a WooCommerce store to the DoWaba AI chatbot. The user documentation in English is
in [readme.txt](./readme.txt).*

**Gerekenler:** WordPress 6.5+, WooCommerce 9.0+, PHP 8.0+, herkese açık https adresi ve bir DoWaba hesabı.

## Kurulum

1. [Releases](https://github.com/acr-yazilim/dowaba-plugins/releases) sayfasından `dowaba-ai-<sürüm>.zip` dosyasını indirin.
2. WordPress yönetiminde **Eklentiler → Yeni ekle → Eklenti yükle** ile zip'i yükleyin ve etkinleştirin.
3. Açılan ekranda **DoWaba'ya bağlan** düğmesine basın. Hesabınız yoksa **Hesabım yok: hesap aç ve bağlan** düğmesine basın.
4. DoWaba'da işletmenizi seçip bağlantıyı onaylayın.
5. Botunuza bir ürün sorun.

Ekran sonradan **WooCommerce → DoWaba AI** menüsündedir. 0.3.x kullanıyorsanız [CHANGELOG](./CHANGELOG.md)'daki geçiş
notunu okuyun.

## Botun kullandığı 10 fonksiyon

Taban adres: `https://magazaniz.com/wp-json/dowaba/v1`. Liste `GET /manifest` ile herkese açıktır; öteki adresler
`Authorization: Bearer <anahtar>` ister.

| Fonksiyon | Adres | İzin |
|---|---|---|
| `wcm_product_search` | `GET /products?q=` | okuma |
| `wcm_product_detail` | `GET /product/{id}` | okuma |
| `wcm_product_compare` | `GET /compare?ids=1,2` | okuma |
| `wcm_stock_check` | `GET /stock?sku=` ya da `?product_id=` | okuma |
| `wcm_category_list` | `GET /categories` | okuma |
| `wcm_order_status` | `POST /order/status` (sipariş numarası + e-posta) | okuma |
| `wcm_customer_lookup` | `POST /customer/lookup` (yalnız kanıtlı WhatsApp numarası) | okuma |
| `wcm_cart_recover` | `POST /cart/recover` (yalnız kanıtlı WhatsApp numarası) | okuma |
| `wcm_order_preview` | `POST /order/preview` | yazma |
| `wcm_order_confirm` | `POST /order/confirm` | yazma |

`wcm_*` adları DoWaba ile sözleşmedir; değiştirilmez.

## Güvenlik

- Anahtarın yalnız SHA-256 özeti saklanır. Anahtar bir kez gösterilir.
- Sipariş oluşturma (yazma izni) kapalı gelir.
- Sipariş iki adımdır: önizleme ve onay. Önizleme 5 dakika ve bir sipariş için geçerlidir. Fiyat değiştiyse sipariş oluşmaz.
- Taslak, özel ve parolalı ürünler ile katalog görünürlüğü "Gizli" olan ürünler okunmaz ve sipariş edilemez.
- Müşterinin adı, son siparişleri ve kayıtlı sepeti yalnız WhatsApp'ta ve yalnız yazan numaranın sahibine açılır. DoWaba
  `identity_channel` ve `identity_phone` alanlarını imzalı WhatsApp mesajından doldurur; yapay zeka bu alanları yazamaz.
  Öteki kanallarda bot sipariş numarasını ve siparişteki e-postayı ister (`wcm_order_status`).
- `+` ile yazılmış numara olduğu gibi karşılaştırılır. `+` olmadan yazılmış numara, yalnız müşterinin fatura ülkesi biliniyorsa
  ve yazım tek anlama geliyorsa eşleşir; mağazanın ülkesi varsayılmaz.
- E-posta ve telefon istek adresinde değil gövdede gider. Böylece sunucunun erişim günlüğüne düşmez.
- Her çağrı mağazanın kendi veritabanına kaydedilir (varsayılan 30 gün). Geçerli anahtarı olmayan isteklerden dakikada en çok
  30 satır yazılır; bağlantı kapalıyken hiç yazılmaz.
- Eklenti kendiliğinden hiçbir sunucuya istek göndermez.

## Kod haritası

| Dosya | Görevi |
|---|---|
| `dowaba-ai-chatbot-for-woocommerce.php` | Eklenti başlığı, sabitler, dosyaları yükleme |
| `includes/class-dowaba-installer.php` | Etkinleştirme: tablo ve varsayılan ayarlar |
| `includes/class-dowaba-api.php` | 10 adres, yetki denetimi, yanıtlar |
| `includes/class-dowaba-auth.php`, `class-dowaba-scope-guard.php` | Anahtar, IP listesi, okuma/yazma izni |
| `includes/class-dowaba-phone.php` | WhatsApp numarasını hesaptaki numarayla karşılaştırma |
| `includes/class-dowaba-catalog.php` | Ürün, kategori, stok okuma |
| `includes/class-dowaba-store-cart.php`, `class-dowaba-memory-session.php` | WooCommerce sepetiyle toplam hesaplama ve sipariş |
| `includes/class-dowaba-order-preview.php` | Onay bekleyen önizleme |
| `includes/class-dowaba-manifest.php` | DoWaba'nın okuduğu fonksiyon listesi |
| `includes/class-dowaba-audit-logger.php` | Çağrı kaydı |
| `includes/class-dowaba-admin.php`, `admin/views/settings.php`, `assets/` | Kurulum ekranı |
| `uninstall.php` | Eklenti silinince ayarları ve tabloyu siler |

## Geliştirme

```bash
bash docker/setup.sh     # test mağazası: http://localhost:8090  (parola: docker/data/admin-password.txt)
bash test/run.sh         # bütün testler, resmi Plugin Check dahil
bash translate.sh        # metin değişince: .pot, .po ve .mo dosyalarını günceller
bash build.sh            # dist/dowaba-ai-<sürüm>.zip
docker compose -f docker/docker-compose.yml down -v   # test mağazasını siler
```

Yeni sürümde aynı numara üç yerde yazar: eklenti başlığı, `DOWABA_AI_VERSION` ve `readme.txt` → `Stable tag`.
`build.sh` üçü aynı değilse durur.

WordPress.org'a gönderme adımları: dowaba deposu `magaza-basvuru/woocommerce.md`.

## Destek ve lisans

[dowaba.com/destek](https://dowaba.com/destek) · [GitHub Issues](https://github.com/acr-yazilim/dowaba-plugins/issues) · [MIT](./LICENSE)
