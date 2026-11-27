=== HikaShop Automation ===
Contributors: hikashop
Tags: hikashop, ecommerce, automation, webhooks, integration
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: {__VERSION__}
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your HikaShop store to {__PLATFORM__}, so new orders, customers and stock alerts reach thousands of other apps, and those apps can update your store.

== Description ==

This plugin connects [HikaShop](https://www.hikashop.com) to {__PLATFORM__}. Install it, copy the API URL and API key it shows into the HikaShop app on {__PLATFORM__}, and build automations without code.

**Triggers (instant)**

* New order
* Order paid
* Order status changed (optionally to one status)
* New customer
* New product
* Product low stock
* New coupon

**Actions**

* Create product
* Update product stock (set, add or subtract, by SKU or id)
* Update product price
* Change order status (with or without the customer email)
* Create or update customer
* Create coupon

**Searches**

* Find order (number or email), find product (SKU), find customer (email), find coupon (code)

Examples: send every paid order to a Google Sheet, add new customers to your mailing list, post a Slack message when a product runs low, create a coupon when someone fills in a form.

Requires HikaShop (Starter, Essential or Business) on WordPress. The same plugin exists for Joomla.

== Installation ==

1. Install and activate HikaShop.
2. Install and activate this plugin.
3. Go to Settings > HikaShop Automation and copy the API URL and the API key.
4. In {__PLATFORM__}, add the HikaShop app and paste them when it asks to connect your shop.

== Frequently Asked Questions ==

= Does it slow down my shop? =

No. HikaShop events only add a line to a queue; the deliveries are sent after the page is done, and retried later if {__PLATFORM__} does not answer.

= How do I revoke access? =

Tick "Make a new key on save" in the settings and save. The old key stops working at once.

== Changelog ==

= 1.0.0 =
* First release.
