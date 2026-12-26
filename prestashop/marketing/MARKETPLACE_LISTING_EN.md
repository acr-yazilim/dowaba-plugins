# PrestaShop Marketplace - product sheet, English

For module version 0.3.0. Copy each block into the field with the same name.
Manage: https://addons.prestashop.com/sellers/en/products/97927
Sister files: `MARKETPLACE_LISTING_FR.md`, `_ES.md`, `_IT.md`. Change all four together.

Rules of the Marketplace used here: no "module", "PrestaShop" or "responsive" in the name; short description
up to 250 characters; at least 3 keywords per language; no contact details and no external links in the texts.

## Category

Customer Communication > Support & Online Chat
(today: Customer Communication > Customer Service. The other chatbots are all in Support & Online Chat.)

## Name

AI Chatbot for WhatsApp & Instagram - DoWaba

## Short description

AI chatbot that answers your customers on WhatsApp and Instagram 24/7 with live prices, stock and order status from your shop. It can also take orders in the chat. No subscription: pay only for the answers.

## Benefits for the merchant

Your customers already ask on WhatsApp and Instagram: Is it in stock? Which size? Where is my parcel? DoWaba AI answers them at any hour, with the real data of your shop.

- Answer faster: the assistant replies day and night, also when you are packing parcels.
- Sell in the chat: it shows products with photo, price and link, and can prepare an order. The order is created only after the customer says yes.
- Always correct data: prices, variants and stock are read from your shop at the moment of the question. No catalogue export, no copy to keep up to date.
- You stay in control: read and order rights are two separate switches. Orders in the chat are off until you switch them on.
- No subscription: load credit and pay per answer, or use your own Gemini or OpenAI key.

## Benefits for the customers

- A quick answer in the app they use every day.
- Product photos, sizes, colours and stock without searching the website.
- Order status and parcel tracking without waiting for office hours.
- A clear summary with shipping and total before every order.

## Features

Products
- Search by words, category, SKU or EAN
- Details with photos, features and all variants, each with its own price and stock
- Comparison of 2 or 3 products
- Stock check

Orders
- Order status with items, carrier and tracking link
- Order in the chat: real taxes, real shipping price of your carriers, minimum order amount, summary and confirmation
- Payment by cash on delivery, bank transfer or check, as set up in your shop. For card payment the assistant sends the product link
- Works with guest checkout, states and provinces, and identity numbers where your country needs them

Customers
- Recognises returning customers on WhatsApp by their proven phone number
- Reminds them of the products left in the cart when they write
- Order data is given only after the order e-mail, or on WhatsApp to the phone number of the order

Security
- The API key is stored only as a hash; optional IP restriction
- Two confirmations at the same moment create one order, not two
- Request log without customer data, deleted automatically

Languages
- Module pages in English, French, Spanish, Italian, German, Polish and Turkish
- The assistant answers in the language of the customer

## Installation

1. Install the module and click Configure. Later you find the page in the menu: Customer Service > DoWaba AI.
2. Click "Start", type in your email address and the 6-digit code you receive. Your DoWaba account is open.
3. Ask your assistant for a product of your shop, on the same page.
4. Connect WhatsApp or Instagram.

You do all of this in your back office. Nothing is sent to DoWaba before you click "Start"; the page tells you what will be sent.

The connection takes a few minutes. WhatsApp or Instagram may need more time to approve your number or account.

## Other (costs and requirements)

- The assistant runs on the DoWaba service. A free DoWaba account is needed.
- The AI answers are paid separately from this purchase: prepaid credit from US$5, or your own Gemini or OpenAI key. New accounts get a small trial credit. When the credit is used up, the assistant pauses; there is no automatic charge.
- WhatsApp may charge its own fees, for example for campaign messages.
- The shop must be reachable on the internet over https.
- PHP 7.1 or newer.

## Keywords

whatsapp, chatbot, ai chatbot, instagram, whatsapp chat, live chat, chatgpt, customer support, order tracking, abandoned cart

## Key benefit (facet)

Conversions. Second choice: Customer satisfaction.

## Screenshots

1000 x 1000 or larger, one set per language, same order:
1. Live catalogue in the chat (`upload/01-live-catalog.jpg`)
2. Confirmed order (`upload/03-confirmed-orders.jpg`)
3. Pay per answer (`upload/02-pay-as-you-go.jpg`)
4. Module page: three steps to connect the shop (`screenshots/module-page-en.png`, real screen; also `-fr`, `-es`, `-it`)
