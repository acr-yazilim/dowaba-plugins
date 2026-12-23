# DoWaba: ikas Uygulama Mağazası liste metni

> Hazırlandı: 23.12.2026. Birincil dil Türkçe, çeviri İngilizce.
> Alan adları ikas'ın yayınlama belgesindeki adlardır:
> https://builders.ikas.com/docs/app-development/admin-app/build-publish
> ikas belgesi karakter sınırı yazmıyor. Mağazadaki 479 uygulamada ölçülen en uzun ad 42, en uzun özet 170 karakterdir;
> özetlerin çoğu 80 karakteri geçmiyor. Aşağıdaki metinler bu ölçüye göre yazıldı.
> Bu metindeki her özellik koddaki bir fonksiyona dayanır. Gerçek mağaza denemesi (dowaba deposu `magaza-basvuru/ikas.md` adım 5) bitmeden
> gönderilmez.

## 1. Uygulama bilgileri

| Alan | Değer |
|---|---|
| Uygulama Mağaza Adı (TR) | DoWaba: WhatsApp için Yapay Zeka Asistanı |
| Uygulama Mağaza Adı (EN) | DoWaba: AI Assistant for WhatsApp |
| Uygulama Kategorisi | Pazarlama |
| Desteklenen Diller | Türkçe, İngilizce, Almanca, Fransızca |
| Fiyat | Ücretsiz (ikas üzerinden plan yok; kullanım DoWaba'da ödenir) |
| Bölge | Hızlı Yayınlama → Ücretsiz Yayınla |
| Web sitesi | https://dowaba.com |
| Destek | https://dowaba.com/destek |
| Gizlilik politikası | https://dowaba.com/privacy |
| Kullanım koşulları | https://dowaba.com/terms |

**Ad neden böyle: ikas araması yalnız uygulama adına bakar (23.12.2026'da ölçüldü).** 479 uygulamanın adı ve özeti ile
arama sonuçları karşılaştırıldı:

| Aranan söz | Adında geçen | Yalnız özetinde geçen | Sonuçta çıkan |
|---|---|---|---|
| WhatsApp | 9 | 11 | adında geçen 9 |
| yapay zeka | 10 | 12 | adında geçen 10 |
| asistan | 12 | 9 | adında geçen 12 |
| müşteri | 9 | 106 | adında geçen 9 |
| Instagram | 2 | 10 | adında geçen 2 |

(Her aramada ayrıca ikas'ın öne çıkardığı aynı dört uygulama görünür.) Özette geçen söz aramada işe yaramaz. Bu yüzden ad;
"WhatsApp", "yapay zeka" ve "asistan" aramalarının üçünde de çıkacak biçimde seçildi. 41 karakterdir. WhatsApp, Meta'nın
markasıdır: "WhatsApp için" sözü uygulamanın neyle çalıştığını söyler, Meta'nın ürünü gibi göstermez.

## 2. Özet Açıklama

**TR:** WhatsApp, Instagram ve sitenizde ürün, stok ve sipariş sorularını cevaplar

**EN:** Answers product, stock and order questions on WhatsApp, Instagram and your website

## 3. Detaylı Açıklama (TR)

**Müşteriniz yazıyor, cevap mağazanızdaki bilgiyle gidiyor**

Müşteri WhatsApp'tan "Bu ayakkabının 42 numarası var mı?" diye yazar. DoWaba ürünü ikas mağazanızda arar, fiyatını ve
stoğunu söyler, ürün sayfasının bağlantısını gönderir. Gece ve hafta sonu da cevap verir.

**Neler yapar?**

- **Ürün bulur.** Müşterinin yazdığı ürünü mağazanızda arar; fiyatını, seçeneklerini ve ürün sayfasının bağlantısını verir.
- **Stoğu söyler.** Beden ve renk gibi seçeneklerin stok durumuna soru geldiği anda bakar.
- **Ürünleri karşılaştırır.** Kararsız müşteri için iki ya da üç ürünü yan yana anlatır.
- **Sipariş durumunu bildirir.** "Siparişim nerede?" sorusunu cevaplar. Sipariş bilgisini yalnız siparişin sahibine
  söyler: telefon numarası ya da e-posta siparişteki bilgiyle eşleşmelidir.
- **Satışı mağazanıza taşır.** Müşteri almaya karar verince ürün bağlantılarını gönderir. Müşteri ödemeyi ikas
  mağazanızda yapar.
- **Konuşmayı size bırakır.** İstediğiniz anda konuşmaya girer, cevabı kendiniz yazarsınız.

**Hangi kanallarda çalışır?**

WhatsApp, Instagram, Messenger, Telegram ve sitenizdeki sohbet penceresi. Bütün mesajlar tek gelen kutusunda toplanır.
Hangi kanalı açacağınızı siz seçersiniz.

**Neyi yapmaz?**

- Sizin yerinize sipariş açmaz ve ödeme almaz.
- Mağazanızdaki ürünü, fiyatı ya da siparişi değiştirmez. Yalnız okuma izni ister.
- Kargo ücretini tahmin etmez. Ücret ödeme sayfasında görünür.

**Nasıl kurulur?**

1. Uygulamayı kurun. DoWaba paneli açılır.
2. DoWaba hesabınızı açın ya da giriş yapın.
3. ikas'ın gösterdiği izinleri onaylayın. Bot fonksiyonları kendiliğinden yüklenir.
4. WhatsApp ya da Instagram hesabınızı bağlayın ve bir ürün sorusuyla deneyin.

**Ücret**

ikas uygulaması ücretsizdir. Botun cevapları DoWaba hesabınızdan ödenir: aboneliksiz kullandıkça öde ya da aylık paket.
Yeni hesaba bir kez 20 TL deneme kredisi tanımlanır. Güncel fiyatlar: https://dowaba.com/fiyatlandirma

## 4. Detaylı Açıklama (EN)

**Your customer writes, the answer comes from your store**

A customer asks on WhatsApp: "Do you have these shoes in size 42?" DoWaba searches your ikas store, tells the price and
stock, and sends the link to the product page. It also answers at night and at weekends.

**What it does**

- **Finds products.** Searches your store for what the customer writes and returns the price, options and product page link.
- **Tells the stock.** Checks the stock of options such as size and colour at the moment of the question.
- **Compares products.** Describes two or three products side by side for an undecided customer.
- **Reports order status.** Answers "Where is my order?". Order details go only to the owner of the order: the phone
  number or e-mail must match the one on the order.
- **Brings the sale to your store.** When the customer decides to buy, it sends the product links. The customer pays in
  your ikas store.
- **Hands the conversation over.** You can join a conversation at any time and write the reply yourself.

**Channels**

WhatsApp, Instagram, Messenger, Telegram and a chat window on your website. All messages arrive in one inbox. You choose
which channels to open.

**What it does not do**

- It does not create orders or take payments on your behalf.
- It does not change products, prices or orders in your store. It asks for read access only.
- It does not guess the shipping fee. The fee is shown on the checkout page.

**Setup**

1. Install the app. The DoWaba panel opens.
2. Create a DoWaba account or sign in.
3. Approve the permissions shown by ikas. The bot functions are installed automatically.
4. Connect your WhatsApp or Instagram account and try it with a product question.

**Price**

The ikas app is free. The bot's replies are paid from your DoWaba account: pay as you go without a subscription, or a
monthly plan. A new account receives a one-time trial credit of 20 TL. Current prices: https://dowaba.com/fiyatlandirma

## 5. İzinler ve gerekçeleri

| İzin | Ne için | EN reason |
|---|---|---|
| `read_products` | Ürün arama, fiyat, seçenek, kategori ve stok cevabı | Product search, price, options, categories and stock answers |
| `read_orders` | Sipariş ve kargo durumu; yalnız siparişin sahibine | Order and shipping status, only for the owner of the order |
| `read_customers` | WhatsApp'tan yazan kişinin telefonunu kendi siparişiyle eşlemek | Matching the phone of the person writing on WhatsApp with their own orders |

Yazma izni istenmez. Sipariş bilgisi modele adres, telefon ya da e-posta olmadan gider.

## 6. Kaynaklar (isteğe bağlı alan)

- Destek: https://dowaba.com/destek
- Fiyatlar: https://dowaba.com/fiyatlandirma
- Gizlilik: https://dowaba.com/privacy

## 7. Görseller

Beş ekran görüntüsü, gerçek panelden ve örnek mağaza verisiyle alınır. Gerçek müşteri adı, telefonu ya da yazışması
görünmez. Ekran ImageGen ile yeniden çizilmez. ikas belgesi ölçü yazmıyor; panel yükleme sırasında ölçü isterse o uygulanır.

1. **Ürün sorusuna cevap:** WhatsApp konuşması. Müşteri ürün sorar, bot fiyatı, stoğu ve ürün bağlantısını verir.
   Başlık: "Fiyatı ve stoğu mağazanızdan okur"
2. **Sipariş durumu:** "Siparişim nerede?" sorusu ve kargo durumu.
   Başlık: "Sipariş durumunu yalnız sahibine söyler"
3. **Gelen kutusu:** WhatsApp, Instagram ve site sohbeti aynı listede.
   Başlık: "Bütün mesajlar tek yerde"
4. **ikas bağlantı ekranı:** bağlı mağaza, "Aktif" etiketi ve kalan iki adım.
   Başlık: "Mağazanızı panelden bağlayın"
5. **Konuşmayı devralma:** personelin bot konuşmasına yazdığı an.
   Başlık: "İstediğiniz an siz yazın"

Logo: DoWaba simgesi, kare, düz zemin.

## 8. İnceleme notu (ikas ekibine)

**TR**

DoWaba, ikas mağazasının ürün, stok ve sipariş bilgisini okuyup mağazanın müşterilerine WhatsApp, Instagram ve site
sohbetinde cevap veren bir müşteri hizmetleri uygulamasıdır.

1. Uygulamayı geliştirme mağazasına kurun. Kurulum adresi sizi DoWaba paneline getirir.
2. Size verdiğimiz inceleme hesabıyla giriş yapın (bilgiler formun gizli alanında).
3. Mağaza adı dolu gelir. "İkas'a Bağlan" düğmesine basın ve izinleri onaylayın.
4. Panelde sitenin sohbet penceresini açın ve şunları yazın:
   - "Hangi ürünleriniz var?" (ürün listesi ve bağlantılar gelir)
   - "<bir ürün adı> stokta var mı?" (seçenek seçenek stok gelir)
   - "Siparişim nerede?" ve bir test siparişinin numarası. Bot önce siparişteki e-postayı ya da telefonu ister;
     yanlış bilgi verirseniz sipariş bilgisi göstermez.

Uygulama yalnız okuma izni ister. Mağazada sipariş, ürün ya da müşteri oluşturmaz ve değiştirmez.

**EN**

DoWaba reads product, stock and order data from the ikas store and answers the store's customers on WhatsApp, Instagram
and website chat.

1. Install the app on a development store. The install address opens the DoWaba panel.
2. Sign in with the review account we provide (credentials are in the private field of the form).
3. The store name is already filled in. Click "Connect to İkas" and approve the permissions.
4. Open the website chat in the panel and write:
   - "Which products do you have?" (a product list with links)
   - "Is <product name> in stock?" (stock per option)
   - "Where is my order?" with the number of a test order. The bot first asks for the e-mail or phone on the order; with
     a wrong value it shows no order data.

The app requests read access only. It does not create or change orders, products or customers.
