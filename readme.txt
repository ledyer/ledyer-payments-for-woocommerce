=== Ledyer Payments for WooCommerce ===
Contributors: ledyerdevelopment, krokedil
Tags: woocommerce, ledyer, ecommerce, e-commerce
Requires at least: 5.0
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 5.6.0
WC tested up to: 11.2.2
Stable tag: 1.0.4
License: GPLv3 or later
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Adds support for B2B payments and invoicing via Ledyer in WooCommerce.

== Description ==

Ledyer Payments for WooCommerce adds support for B2B payments via Ledyer. It enables invoice payments for all customers, regardless of credit status. Ledyer handles credit checks, collections, and payment administration.

The plugin integrates directly with the Ledyer API and supports fallback options such as pre-invoicing when credit limits are exceeded. You can also configure flexible payment terms per customer.

Requires an active Ledyer merchant account.

== Installation ==

1. Upload the plugin to the /wp-content/plugins/ledyer-payments-for-woocommerce directory or install it via the WordPress plugin admin panel.
2. Activate the plugin through the “Plugins” menu in WordPress.
3. Go to **WooCommerce > Settings > Payments** and enable **Ledyer Payments**.
4. Enter your API credentials provided by Ledyer.
5. Save your settings and start accepting B2B payments.

== Frequently Asked Questions ==

= Do I need a Ledyer account? =
Yes. The plugin requires an active Ledyer merchant account to function.

= Is sandbox/test mode supported? =
Yes. The plugin supports Ledyer’s test environment using sandbox credentials.

= Does it work with the WooCommerce Checkout block? =
Yes, with WooCommerce 8.5 or later. On older WooCommerce versions, use the classic (shortcode) checkout.

== Screenshots ==

1. Ledyer Payments settings page in WooCommerce admin.
2. Ledyer as a payment option during checkout.

== External Services ==

This plugin connects to the Ledyer Payments API to process payments and manage orders.

**Sandbox environment:**
- https://auth.sandbox.ledyer.com
- https://api.sandbox.ledyer.com
- https://checkout.sandbox.ledyer.com
- https://payments.sandbox.ledyer.com

**Live environment:**
- https://auth.live.ledyer.com
- https://api.live.ledyer.com
- https://checkout.live.ledyer.com
- https://payments.live.ledyer.com

Data is transmitted:
- when the checkout page is loaded,
- when an order is placed,
- and during authentication.

The data includes order details, customer information, and payment amounts.

Privacy Policy: https://static.ledyer.com/docs/ALL/en-US/privacy_policy.pdf
Terms of Service: https://static.ledyer.com/docs/SE/en-US/payments_terms.pdf

== License ==

This plugin is licensed under the GNU General Public License v3. See license.txt for details.

== Changelog ==

= 2026.11.11  	- version 1.0.4 =
* Fix           - If creating the Ledyer order fails after the payment is authorized, the plugin now tries again on the order confirmation page and from Ledyer's authorization webhook, so the WooCommerce order no longer ends up without a Ledyer order.
* Fix           - The authorization webhook is now handled right away and returns an error when processing fails, so Ledyer can retry it.
* Fix           - The billing country sent when creating the Ledyer order is now taken from the order, so it is also correct when the order is created from the webhook.
* Fix           - Only one request at a time can confirm an order, which stops the confirmation page and the webhook from processing the same order twice.
* Fix           - Customers are now sent to the order confirmation page when creating the Ledyer order fails, instead of seeing an error that could lead them to pay again.
* Tweak         - An order note is added when the Ledyer order could not be created, and another when it was later created successfully.
* Tweak         - Updated the krokedil/wp-api dependency to 1.2.2, so the correct user agent is sent to Ledyer.

= 2026.10.15  	- version 1.0.3 =
* Fix           - Re-release of 1.0.2 to WordPress.org.

= 2026.10.15  	- version 1.0.2 =
* Tweak         - Orders now stay On hold until Ledyer has confirmed the payment and marked the order ready for capture, aligning order status handling with Ledyer Checkout.

= 2026.08.11  	- version 1.0.1 =
* Tweak         - Security level handling is now managed by Ledyer and the security level option has been removed from plugin settings.

= 1.0.0 =
* Initial release.
