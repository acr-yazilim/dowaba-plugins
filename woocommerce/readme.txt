=== DoWaba AI Chatbot for WooCommerce ===
Contributors: dowaba
Tags: ai chatbot, chatbot, whatsapp, instagram, live chat
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.4.2
License: MIT
License URI: https://opensource.org/licenses/MIT

AI chatbot that answers WhatsApp, Instagram and website messages with your live products, prices and stock, and takes orders after approval.

== Description ==

Your customers ask the same questions every day: "Is this in stock?", "How much is shipping?", "Where is my order?". DoWaba AI Chatbot for WooCommerce lets an AI assistant answer them with the real data of your store.

The assistant works in the channels that you connect to your DoWaba account: WhatsApp, Instagram, Facebook Messenger, Telegram, e-mail and the chat box of your website. This plugin gives the assistant access to your products and orders.

= What the chatbot can do =

* **Find products** by name, SKU or category, with price, stock state and picture.
* **Explain a product**: description, attributes, sizes and colors, sale price.
* **Compare** two or three products.
* **Send a checkout link** that puts the product in the cart (WooCommerce 10 or later).
* **Tell the state of an order**. The customer must know the order number and the e-mail address of the order.
* **Recognize a returning customer on WhatsApp**: first name, last orders and the cart that was left behind.
* **Create an order in the chat**, if you allow it. The customer sees the items, the shipping cost and the total, and approves them. Then the order is created and the customer gets a payment link.

Prices, taxes, shipping zones and stock rules come from your WooCommerce settings. The plugin does not calculate its own prices.

= You stay in control =

* The chatbot sees only products that visitors can find. Drafts, private products, password protected products and products with the catalog visibility "Hidden" are never shown.
* Customer data is only for its owner. The chatbot sees the last orders and the saved cart of a customer only on WhatsApp, and only if the number of the sender is the number of the account. In every other channel it needs the order number and the e-mail address of the order.
* Creating orders is off until you turn it on.
* No order without approval. If a price changes after the approval, no order is created and the customer is asked again.
* Every call of the chatbot is written to a log on your own site.
* You can disconnect with one click.

= Setup takes three steps =

1. Install and activate the plugin. The setup screen opens.
2. Press "Connect to DoWaba". If you have no account, press "I have no account: create one and connect".
3. In DoWaba, choose your business and confirm. Then connect your WhatsApp or Instagram account there.

= Is it free? =

The plugin is free. It needs a DoWaba account, and DoWaba is a paid service: you load credit and pay for what the assistant uses. There are also monthly plans. See the [current prices](https://dowaba.com/fiyatlandirma).

= More information =

* [All e-commerce integrations of DoWaba](https://dowaba.com/entegrasyonlar)
* [Help and support](https://dowaba.com/destek)
* [Source code on GitHub](https://github.com/acr-yazilim/dowaba-plugins/tree/main/woocommerce)

== Installation ==

1. In your WordPress admin, open Plugins > Add New Plugin and search for "DoWaba".
2. Press "Install Now" and then "Activate". WooCommerce must be active.
3. The setup screen opens. You also find it under WooCommerce > DoWaba AI.
4. Press "Connect to DoWaba". DoWaba opens in a new tab with the address and the access key of your store.
5. Sign in or sign up, choose your business and confirm the connection.
6. Ask your chatbot about a product.

Your store must have a public address with https. A store on your own computer (localhost) cannot be connected.

== External services ==

This plugin connects your store to DoWaba (https://dowaba.com), the service that runs the AI chatbot. The plugin has no function without this service.

**Nothing is sent before you press "Connect to DoWaba".** The plugin loads no script from other servers, does not track visitors and never calls DoWaba by itself.

What is sent, and when:

* **When you press "Connect to DoWaba"**: your browser opens dowaba.com with the address of your store and a new access key.
* **After you connect, when a customer writes to your chatbot**: DoWaba calls your store with this key and reads what it needs for the answer. This can be product data (name, price, stock, description, pictures), categories, and the state, total, city and country of an order. On WhatsApp, DoWaba also sends the phone number of the sender to your store. If one customer account has this number, DoWaba gets the first name, the last orders and the saved cart of this customer.
* **If you allow orders in the chat**: DoWaba sends the name, phone, e-mail and address that the customer wrote in the chat to your store, and gets the order number, the total and the payment link back.

DoWaba uses AI providers, for example Google Gemini and OpenAI, to write the answers.

DoWaba is provided by ACR Yapay Zeka: [terms of service](https://dowaba.com/legal/tos?lang=en), [privacy notice](https://dowaba.com/legal/aydinlatma?lang=en), [list of the service providers of DoWaba](https://dowaba.com/legal/alt-isleyenler?lang=en).

== Frequently Asked Questions ==

= Do I need a DoWaba account? =

Yes. You can create one during the setup. New accounts get a small trial credit after the phone number is verified.

= Does the plugin add a chat box to my website? =

No. The plugin gives the chatbot access to your products and orders. The website chat box is a separate script that you get in your DoWaba account.

= Which channels does the chatbot answer? =

WhatsApp, Instagram, Facebook Messenger, Telegram, e-mail and the DoWaba chat box of your website. You connect them in your DoWaba account.

= Can somebody ask the chatbot about the orders of another person? =

No. A phone number or an e-mail address that somebody types in the chat is not a proof. See "You stay in control".

= Can the chatbot create orders without asking the customer? =

No. An order needs two calls: a preview with the total, and a confirmation after the customer approves it. A preview is valid for five minutes and for one order. This function is also off until you turn it on.

= How does the customer pay? =

The customer opens the payment link of the order and chooses one of the payment methods of your store. The chatbot never asks for card data.

= Which languages does the chatbot speak? =

It answers in the language of the customer. The setup screen of this plugin is available in English and Turkish.

= Does it work with High-Performance Order Storage (HPOS)? =

Yes. The plugin uses only the order functions of WooCommerce and declares its compatibility.

= DoWaba cannot reach my store. What can I do? =

Open Advanced settings and press "Test the connection". Usual reasons: the store is on localhost, a security or maintenance plugin blocks the WordPress REST API, or the server removes the "Authorization" header.

= I used version 0.3 from GitHub. How do I update? =

Install this version, then deactivate and delete the old plugin named "DoWaba AI — Sell on WhatsApp, Instagram & TikTok". This also deletes the old access key. Then open WooCommerce > DoWaba AI and connect again. In DoWaba, select "Replace existing connection", so the chatbot gets the new function list.

= What happens when I delete the plugin? =

The settings, the access key and the call log are deleted. Your orders stay.

== Screenshots ==

1. First step: connect your store or create an account.
2. Connected store: last call and the switch for orders in the chat.
3. Advanced settings: connection test, allowed addresses and call log.

== Changelog ==

= 0.4.2 =
* Fixed: the product search could miss a product that is for sale when many hidden products matched the same words.

= 0.4.1 =
* Security: a customer is recognised on WhatsApp only when the phone number in the account has exactly one meaning. In some countries (for example Italy, Germany and Austria) the number of another customer could match.

= 0.4.0 =
* New: one-click connection. The setup screen opens after the activation.
* New: checkout links, variations and price ranges for the chatbot.
* Changed: totals, taxes and shipping costs come from your WooCommerce settings. Earlier versions used a fixed shipping cost.
* Fixed: the payment link opens the payment page of the order.
* Fixed: draft, private, password protected and hidden products are never shown to the chatbot.
* Security: the last orders and the saved cart of a customer are available only for the proven WhatsApp number of the sender. Page caches cannot store the answers. E-mail addresses and phone numbers are never part of a request address, so they do not reach the access log of the server.
* Turkish translation, compatibility with HPOS and the block checkout.

The complete history is in [CHANGELOG.md](https://github.com/acr-yazilim/dowaba-plugins/blob/main/woocommerce/CHANGELOG.md).

== Upgrade Notice ==

= 0.4.2 =
The chatbot finds every product that is for sale, also when hidden products match the same words.

= 0.4.1 =
Security: the phone number of another customer can no longer match the person who writes on WhatsApp.

= 0.4.0 =
Connect your store again after this update and select "Replace existing connection" in DoWaba. Deleting the old plugin also deletes its access key, so the chatbot cannot read your store until you connect again.
