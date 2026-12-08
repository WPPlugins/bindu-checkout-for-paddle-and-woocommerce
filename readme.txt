=== Bindu Checkout for Paddle and WooCommerce ===
Contributors: sharabindu
Tags: paddle, paddle billing, woocommerce payments, payment gateway, checkout
Donate link: https://donate.stripe.com/cN25libT35t72c07ss
Requires at least: 6.0
Tested up to: 7.1.5
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept WooCommerce payments with Paddle Billing. Paddle handles sales tax and VAT as merchant of record. Classic and block checkout, refunds, sandbox.

== Description ==

**Bindu Checkout for Paddle and WooCommerce** adds [Paddle Billing](https://www.paddle.com) as a payment gateway in your WooCommerce store. Customers pay in a fast, secure Paddle checkout, and Paddle acts as the **merchant of record**: it collects and remits sales tax / VAT for you and handles payment-related customer inquiries.

Setup takes a few minutes. Paste your Paddle API key and client-side token, save, and the webhook is created for you. There is **no need to create products or prices in Paddle**: your WooCommerce products, shipping and fees are sent to Paddle automatically at checkout.

👉 [View Demo](https://woodevkit.com/) | [Get Pro](https://sharabindu.com/plugins/paddle-checkout-for-woocommerce/) | [Documentation](https://woodevkit.com/docs/getting-started/)

= Why use Paddle with WooCommerce? =

* **Merchant of record**: Paddle takes care of sales tax and VAT collection and remittance on your behalf.
* **Many ways to pay**: card, PayPal, Apple Pay and Google Pay, depending on your Paddle account and the customer's location.
* **Built for digital products and software**: a good fit for plugins, themes, downloads, SaaS and online courses.
* **Localised pricing**: with automatic currency conversion enabled in Paddle, customers can see prices in their own currency.

= Features =

* Paddle payment gateway for the **classic checkout** and the **WooCommerce Cart & Checkout Blocks**
* **"Pay with Paddle" button** on the cart page
* **Overlay or inline** Paddle checkout, **one-page or multi-page** style, **light or dark** theme
* **No Paddle product or price setup**: products, shipping and fees are sent to Paddle automatically
* **"Billed" checkout**: the customer's email, name and address are sent to Paddle, so the popup opens ready to pay
* **Refunds** from the WooCommerce order screen (sent to Paddle as adjustments)
* **Live and sandbox modes**, automatic webhook creation and webhook signature verification
* **Paddle meta box on the order**: totals, Paddle fees, tax withheld and earnings
* **Paddle payment links** (`?_ptxn=`) open the Paddle checkout on your own site
* Customisable gateway title, description, icon and button text, with a ready-made **Paddle Yellow** button template
* **Log files** with secrets masked (WooCommerce → Paddle Logs)
* Compatible with **High-Performance Order Storage (HPOS)** and the Cart & Checkout Blocks

= How to add Paddle payments to a WooCommerce website =
[youtube https://youtu.be/CyEWi8pJk3s]

= How to get your Paddle API key and client-side token (step by step) =
[youtube https://youtu.be/nf-na0z6G8s]

= Pro version =

Need subscriptions or one-click buy buttons? **Bindu Checkout for Paddle and WooCommerce Pro** adds:

* **Subscriptions and recurring products**, the Paddle Subscriptions list and the My Account subscriptions tab
* **Paddle product and price connection** in the product editor (one-time and recurring, trials, variations, Restrict mode)
* **Order buttons** on the single product page and on archive pages
* **Instant Checkout block** and shortcodes, to sell from any page
* **VAT Invoice** and the VAT number field

[See all Pro features](https://sharabindu.com/plugins/paddle-checkout-for-woocommerce/)

== External services ==

This plugin connects to the Paddle Billing service (https://www.paddle.com) to create and process payments. It is required for the plugin to work.

* **Paddle API** (`https://api.paddle.com`, or `https://sandbox-api.paddle.com` in sandbox mode): when a customer pays, and when you refund an order or save the gateway settings, the plugin sends the order lines (name, amount, quantity, currency), the order number and site URL, and, with the "Billed" checkout status, the customer's email, name and billing address. It also creates and reads the webhook notification setting in your Paddle account.
* **Paddle.js** (`https://cdn.paddle.com/paddle/v2/paddle.js`): loaded in the visitor's browser on the cart and checkout pages to open the Paddle checkout. Paddle receives the data the customer enters in the payment form.

Terms of service: https://www.paddle.com/legal/terms
Privacy policy: https://www.paddle.com/legal/privacy

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
3. In Paddle → Developer tools → Authentication, create an API key and a client-side token.
4. Go to WooCommerce → Settings → Payments → Paddle [Bindu], paste the keys, enable the gateway and save. The webhook is created automatically on a public HTTPS site.
5. In Paddle (sandbox and live separately): Checkout → Checkout settings → Default payment link = your site URL. This is required, otherwise Paddle refuses to create checkouts.
6. Place a test order.

== Frequently Asked Questions ==

= What is Paddle and why is it a "merchant of record"? =

Paddle is a payment platform that sells your products to the customer on your behalf. As merchant of record it calculates, collects and remits sales tax / VAT, so you do not have to register for tax in every country yourself.

= Do I need to create products in Paddle? =

No. Products, shipping and fees are sent to Paddle at checkout as one-off prices.

= Does it work with the WooCommerce block checkout? =

Yes. The gateway works with both the classic checkout and the Cart & Checkout Blocks. The block checkout always uses the Paddle overlay.

= Can I test payments before going live? =

Yes. Enable sandbox mode and use the keys from a Paddle Sandbox account. Live payments need your domain to be approved by Paddle first (Paddle dashboard → Checkout → Website approval).

= Does it support refunds? =

Yes. Refund an order from the WooCommerce order screen and the refund is sent to Paddle.

= Does it support subscriptions? =

Not in the free version. Subscriptions and recurring products are part of the Pro version.

= Is it compatible with HPOS? =

Yes, the plugin is compatible with High-Performance Order Storage.

= Can I use the free and Pro versions together? =

Only one of them runs at a time. If Pro is active, the free version pauses itself and shows a notice, so you can deactivate it.

= Where are the logs? =

WooCommerce → Paddle Logs. Files are stored in `wp-content/uploads/bindu-paddle-logs` and are blocked from direct web access.

= Why does Paddle say it cannot create the checkout? =

Set Default payment link to your site URL in Paddle → Checkout → Checkout settings. Do this separately for sandbox and live.

== Screenshots ==

1. WooCommerce checkout with the "Continue with Paddle" button.
2. Secure Paddle overlay checkout with card and PayPal options, plus tax shown clearly.
3. "Pay with Paddle" button on the cart page.
4. Paddle [Bindu] listed in WooCommerce → Settings → Payments.
5. Quick setup guide and status badges at the top of the gateway settings.
6. Gateway settings: title, description, icon, button template, and live and sandbox keys with automatic webhook.
7. Advanced options: checkout status, currency type, tax category, checkout style and theme, cart button and order currency.
8. Pro: "Order now" buttons on the shop and archive pages.
9. Pro: "Order now" button on the single product page.
10. Pro: subscription checkout for recurring products.
11. Pro: Instant Checkout block in the block editor.

== Changelog ==

= 1.0.1 =
* Initial release on WordPress.org.

== Upgrade Notice ==

= 1.0.1 =
First public release.