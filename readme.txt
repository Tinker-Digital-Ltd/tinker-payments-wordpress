=== Tinker Payments for WordPress ===
Contributors: tinker
Tags: payments, mpesa, paystack, stripe
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept payments through Tinker Payments on any WordPress site, without WooCommerce.

== Description ==

* `[tinker_payment amount="100" currency="KES" description="Donation"]` shortcode with a payment form.
* Payments recorded in a private `tinker_payment` post type.
* Signed webhook endpoint at `/wp-json/tinker-wp/v1/webhook`.
* `tinker_payment_status_changed` action for other plugins.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/`.
2. Run `composer install --no-dev` in the plugin directory.
3. Activate the plugin and open Settings -> Tinker Payments.

== Changelog ==

= 0.1.0 =
* Initial release.
