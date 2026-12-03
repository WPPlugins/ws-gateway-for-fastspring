=== WS Gateway for FastSpring ===
Contributors: wooskins
Tags: payment gateway, fastspring, merchant of record, digital products, software
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept card, PayPal and local payments in WooCommerce through FastSpring, the merchant of record for software, SaaS and digital goods.

== Description ==

WS Gateway for FastSpring connects WooCommerce to [FastSpring](https://fastspring.com/), a merchant of record: FastSpring sells to your customer, charges the right sales tax or VAT, sends the receipt, handles payment disputes and pays you out. You keep selling from your own WooCommerce store.

How it works:

* The customer fills in the WooCommerce checkout and chooses FastSpring.
* The plugin creates a FastSpring checkout session on your server with the order total, a short description of the items and the customer's contact details, and sends the customer to FastSpring's secure web checkout.
* The customer pays with a card, PayPal, Apple Pay, Google Pay or a local payment method that FastSpring offers in their country.
* FastSpring sends a signed webhook. The plugin checks the signature and marks the order paid, so WooCommerce sends its emails and grants downloads as usual.

Features:

* **One product in FastSpring for your whole store.** Each order is sold as that product with the order total as a custom price: you do not recreate your WooCommerce products in FastSpring.
* **Server-side sessions.** The price is set by your server with your API credentials, so a customer cannot change it. Every session carries order tags signed for that one order.
* **Verified webhooks.** Every webhook is checked with your HMAC SHA256 secret. Orders are marked paid, on hold, failed, refunded or charged back.
* **Refunds both ways.** The Refund button on an order refunds the whole order or part of it in FastSpring. Refunds made in the FastSpring app are recorded on the WooCommerce order.
* **Test mode** with FastSpring test orders. Test orders are refused while test mode is off.
* **Checkout block and classic checkout**, High-Performance Order Storage (HPOS) compatible.
* **Hooks for developers:** the `wsgfs_session_request` filter and the `wsgfs_webhook` action for every event, including subscription events.

You need a FastSpring seller account. FastSpring charges its own fees; this plugin is free.

This plugin is made by [WooSkins](https://wooskins.com/), makers of AI-ready WooCommerce block themes and WooCommerce plugins. It is not affiliated with or endorsed by FastSpring.

= More payment gateways from WooSkins =

Free WooCommerce gateways for other merchants of record, built the same way (signed webhooks, refunds, Checkout block):

* [WS Gateway for PayPro Global](https://wordpress.org/plugins/ws-gateway-for-paypro-global/)
* [WS Gateway for Polar](https://wordpress.org/plugins/ws-gateway-for-polar/)
* [WS Gateway for Paddle](https://wooskins.com/plugins/ws-gateway-for-paddle/)
* [WS Gateway for Lemon Squeezy](https://wooskins.com/plugins/ws-gateway-for-lemon-squeezy/)

See all [WooCommerce payment plugins from WooSkins](https://wooskins.com/plugins/woocommerce-payments/).

== Installation ==

1. Install and activate WooCommerce, then this plugin (Plugins > Add New, search for "WS Gateway for FastSpring").
2. In the FastSpring app, create one product for store orders (for example `store-order`), note your checkout path (store ID and checkout ID, for example `yourstore/main`) and create API credentials (Developer Tools > APIs > API Credentials).
3. Go to **WooCommerce > Settings > Payments > FastSpring**. Enter the checkout path, the product path, the API username and password, and choose a webhook secret.
4. The settings page shows the **webhook URL**. In FastSpring (Developer Tools > Webhooks) add it with the same HMAC SHA256 secret, get webhooks from live and test orders, and select order.completed, order.failed, order.canceled, order.payment.pending, return.created and chargeback.created.
5. Turn on test mode and place a test order with a FastSpring test card. Check that the order becomes Processing or Completed. Then turn test mode off.

The full setup guide is on the [plugin page at WooSkins](https://wooskins.com/plugins/ws-gateway-for-fastspring/).

== Frequently Asked Questions ==

= Do I have to create every product in FastSpring? =

No. You create one product for store orders. The plugin sells each order as that product with the order total as its price and the order items as its description.

= Which currencies are supported? =

The order is sent in your WooCommerce store currency as a custom price. Use a currency FastSpring supports.

= Why is my order still Pending payment? =

The order is marked paid when FastSpring's order.completed webhook arrives. Check the webhook URL, the selected events and that the HMAC secret is the same in both places. Turn on the debug log (WooCommerce > Status > Logs) to see each webhook. Failed webhooks can be retried in FastSpring under Developer Tools > Webhooks > Log.

= Does it support subscriptions? =

Version 1.0 takes one-time payments for any WooCommerce order. FastSpring subscription events reach the `wsgfs_webhook` action, so a developer can handle them.

= Can customers change the price? =

No. The session, including the price, is created by your server with your API credentials, and the webhook is only accepted with your HMAC signature and order tags that match the order's total and currency.

= Where can I get help? =

Ask in the plugin's support forum here on WordPress.org, or [contact WooSkins](https://wooskins.com/contact/).

== External services ==

This plugin connects to FastSpring (fastspring.com), the payment provider that processes the payment.

* **Checkout session:** when a customer chooses FastSpring and places an order, your server sends to https://api.fastspring.com the order number, order total, currency, a short list of the ordered items, the store name and domain, the customer's billing email, first and last name, company, phone and country, the site language and the WooCommerce customer ID. The customer is then sent to FastSpring's checkout. Nothing is sent before the customer places the order.
* **Webhooks:** FastSpring sends payment events to your site. The plugin only receives them.
* **Refunds:** only when a store manager refunds an order in WooCommerce, the plugin sends the FastSpring order ID, the amount and the reason to https://api.fastspring.com.

FastSpring [terms of use](https://fastspring.com/terms-use/) and [privacy policy](https://fastspring.com/privacy/).

The plugin does not track usage and sends no data to WooSkins.

== Screenshots ==

1. The settings page with the webhook URL to copy into FastSpring.
2. FastSpring in the WooCommerce Checkout block.

== Changelog ==

= 1.0.0 =
* First release: server-side checkout sessions with a custom price, signed webhooks, refunds both ways, test mode, Checkout block, HPOS.

== Upgrade Notice ==

= 1.0.0 =
First release.
