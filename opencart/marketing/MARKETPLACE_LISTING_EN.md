# OpenCart Marketplace sayfası: İngilizce metin

Satıcı panelindeki **Description** alanına `text` bloğu olduğu gibi yapıştırılır. Türkçe karşılığı: `MARKETPLACE_LISTING.md`.
Yükleme sırası: dowaba deposu `magaza-basvuru/opencart.md`.

**Neden düz metin?** 23.12.2026'da canlı sayfa ölçüldü:

- Marketplace Markdown'ı çevirmez. `#`, `**` ve `---` ekranda işaret olarak görünür.
- Açıklama ilk emojide kesilir (4 baytlık karakter). Eski metnin yalnız ilk iki paragrafı görünüyordu.
- `test/run.sh` bu iki hatayı aşağıdaki bloklarda arar.

Satıcı panelinde kalın yazı ve liste düğmesi varsa büyük harfli başlıkları kalın yapabilirsin. Metni değiştirme.

## Extension name

```text
AI Chatbot & Live Chat for WhatsApp, Instagram, Web - DoWaba
```

Rakiplerin indirme alan adları ne yaptığını söylüyor: "AI Chatbot & Live Chat Software" 8.407, "Smartsupp" 7.469 indirme.
"Integration" ve yalnız marka adı arayan kişiye bir şey anlatmaz.

## Compatibility

Yalnız denenen sürümler işaretlenir: **4.1.0.4, 4.0.2.3, 3.0.5.1, 3.0.3.9**.
Genel "4.x.x.x" ve "3.x.x.x" kutusu yetmez: sürüm süzgeci kullanan kişi bizi görmüyor (ölçüm: dowaba deposu `magaza-basvuru/opencart.md`).

## Description

```text
DoWaba is an AI assistant that answers your customers on WhatsApp, Instagram, Messenger, Telegram, e-mail and your website chat. This extension connects it to your OpenCart store, so it answers with your real products, prices and stock.

Customers ask the same questions every day: Do you have this? How much is it? Is it in stock? Where is my order? The assistant answers right away, day and night. You see every conversation in one inbox and can take over whenever you want.


WHAT THE ASSISTANT CAN DO WITH YOUR STORE

- Find products by name, keyword or product code and send the price, stock and link
- Answer questions about a product from its description and attributes
- Compare two or three products
- List your categories
- Tell the status of an order when the customer gives the order number and the e-mail address of that order
- Optional and off by default: create a cash on delivery order. The customer first sees a summary with items, shipping, tax and total. The order is created only after a clear yes.


SETUP

1. Create a free account at https://dowaba.com/admin/login?signup=1&src=opencart and add your business. No credit card is needed.
2. In OpenCart open Extensions > Installer and upload dowaba_ai.ocmod.zip. The same file works on OpenCart 3 and 4. Do not rename it.
3. OpenCart 4 only: in the list on the same page, press the green plus button (Install) next to DoWaba.
4. Open Extensions > Extensions and choose Modules in the list at the top. Next to DoWaba AI press the green plus button (Install), then the pencil button (Edit).
5. Press the "Connect to DoWaba" button. DoWaba opens with the form already filled in. Choose your business and press "Connect & Import".

Then connect a channel in DoWaba, for example your WhatsApp number, and send yourself a test message.


COST

This extension is free and open source (MIT license). DoWaba is a paid online service with prepaid credit. You do not have to buy a subscription. New accounts get a small trial credit, so you can test it with your own store first. Current prices: https://dowaba.com/fiyatlandirma


CONTROL AND PRIVACY

- DoWaba reads products, stock, categories, orders and customer records. It cannot create orders until you allow it in the settings.
- A customer record is used only for the person who is writing, on WhatsApp, matched by the sender's phone number. On other channels the customer gives the order number and e-mail address.
- The connection uses a private key. Your store keeps only its hash, and you can replace the key at any time.
- Every request from DoWaba is listed in a log inside your OpenCart admin.


GOOD TO KNOW

- Your store must be open on the internet. A store on localhost cannot be connected.
- For products with required options such as size or colour, the assistant sends the product link instead of creating an order.
- Shipping in the order summary comes from your Flat Rate or Free Shipping settings. With other shipping methods the assistant says that the store will confirm the cost.
- There is no online payment link. Orders created by the assistant are cash on delivery.


TESTED WITH

OpenCart 4.1.0.4, 4.0.2.3, 3.0.5.1 and 3.0.3.9

The extension screens are in English and Turkish.


SUPPORT

https://dowaba.com/destek
Source code: https://github.com/acr-yazilim/dowaba-plugins
```

## Short description (alan varsa, en çok 200 karakter)

```text
AI assistant for WhatsApp, Instagram, Messenger, Telegram, e-mail and website chat. Answers customers with the live products, prices and stock of your OpenCart store. Free extension.
```
