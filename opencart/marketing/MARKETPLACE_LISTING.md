# OpenCart Marketplace sayfası: Türkçe metin

Marketplace sayfası İngilizcedir; oraya `MARKETPLACE_LISTING_EN.md` yapıştırılır. Bu dosya aynı metnin Türkçesidir:
Türkçe forum, Türkçe pazaryeri ve dowaba.com sayfası için. İki metin birlikte güncellenir.

Kural: yalnız bugün çalışan özellik yazılır. TikTok mesajlaşması, ödeme bağlantısı, uydurma yorum ve sayı yazılmaz.

## Ad

```text
WhatsApp, Instagram ve Site İçin Yapay Zeka Chatbot ve Canlı Destek - DoWaba
```

## Açıklama

```text
DoWaba; WhatsApp, Instagram, Messenger, Telegram, e-posta ve site sohbetinde müşterilerine cevap veren yapay zeka asistanıdır. Bu eklenti onu OpenCart mağazana bağlar. Asistan mağazandaki gerçek ürün, fiyat ve stokla cevap verir.

Müşteriler her gün aynı şeyleri sorar: Bu ürün var mı? Fiyatı ne? Stokta mı? Siparişim nerede? Asistan gece gündüz hemen cevap verir. Bütün konuşmaları tek kutuda görürsün ve istediğin an konuşmayı devralırsın.


ASİSTAN MAĞAZANLA NE YAPAR

- Ürünü ad, anahtar kelime ya da ürün koduyla bulur; fiyatı, stoku ve bağlantıyı gönderir
- Ürün açıklamasına ve özelliklerine bakarak soru cevaplar
- İki ya da üç ürünü karşılaştırır
- Kategorileri listeler
- Müşteri sipariş numarasını ve o siparişin e-posta adresini verince sipariş durumunu söyler
- İsteğe bağlı, kapalı gelir: kapıda ödemeli sipariş oluşturur. Müşteri önce ürünleri, kargoyu, vergiyi ve toplamı görür. Sipariş yalnız açık bir evet cevabından sonra oluşur.


KURULUM

1. https://dowaba.com/admin/login?signup=1&src=opencart adresinde ücretsiz hesap aç ve işletmeni ekle. Kredi kartı istenmez.
2. OpenCart'ta Eklentiler > Yükleyici sayfasını aç ve dowaba_ai.ocmod.zip dosyasını yükle. Aynı dosya OpenCart 3 ve 4'te çalışır. Dosyanın adını değiştirme.
3. Yalnız OpenCart 4: aynı sayfadaki listede DoWaba satırının yeşil artı düğmesine (Kur) bas.
4. Eklentiler > Eklentiler sayfasında üstteki listeden Modüller'i seç. DoWaba AI satırında önce yeşil artı (Kur), sonra kalem (Düzenle) düğmesine bas.
5. "DoWaba'ya bağlan" düğmesine bas. DoWaba, formu doldurulmuş olarak açılır. İşletmeni seç ve "Bağla ve İçe Aktar" düğmesine bas.

Sonra DoWaba'da bir kanal bağla (ör. WhatsApp numaran) ve kendine bir deneme mesajı gönder.


ÜCRET

Eklenti ücretsizdir ve açık kaynaktır (MIT lisansı). DoWaba, ön ödemeli krediyle çalışan ücretli bir hizmettir; abonelik almak zorunda değilsin. Yeni hesaba küçük bir deneme kredisi yüklenir, önce kendi mağazanla deneyebilirsin. Güncel fiyatlar: https://dowaba.com/fiyatlandirma


DENETİM VE GİZLİLİK

- DoWaba ürünleri, stokları, kategorileri, siparişleri ve müşteri kayıtlarını okur. Ayarlardan izin vermeden sipariş oluşturamaz.
- Müşteri kaydı yalnız yazan kişinin kendisi için, WhatsApp'ta, gönderenin numarasıyla kullanılır. Öbür kanallarda müşteri sipariş numarasını ve e-postasını verir.
- Bağlantı özel bir anahtarla korunur. Mağaza anahtarın yalnız özetini saklar; anahtarı istediğin an yenilersin.
- DoWaba'nın her isteği OpenCart yönetim panelindeki kayıtta görünür.


BİLMEN GEREKENLER

- Mağazan internete açık olmalı. localhost üzerindeki mağaza bağlanamaz.
- Beden ya da renk gibi zorunlu seçeneği olan üründe asistan sipariş oluşturmaz, ürün bağlantısını gönderir.
- Özetteki kargo ücreti Sabit Ücret ya da Ücretsiz Kargo ayarından gelir. Başka kargo yönteminde asistan ücreti mağazanın bildireceğini söyler.
- Çevrimiçi ödeme bağlantısı yoktur. Asistanın oluşturduğu sipariş kapıda ödemelidir.


DENENEN SÜRÜMLER

OpenCart 4.1.0.4, 4.0.2.3, 3.0.5.1 ve 3.0.3.9

Eklenti ekranları Türkçe ve İngilizcedir.


DESTEK

https://dowaba.com/destek
Kaynak kod: https://github.com/acr-yazilim/dowaba-plugins
```
