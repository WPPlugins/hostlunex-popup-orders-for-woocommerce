=== HostLunex Popup Orders for WooCommerce ===
Contributors: hostlunextech
Tags: woocommerce, quick checkout, popup checkout, one page checkout, cash on delivery
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 9.5
Stable tag: 4.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Compact quick checkout popup modal for WooCommerce with variation switcher, low-stock badge, delivery zones, coupon validation, and lead capture.

== Description ==

HostLunex Popup Orders for WooCommerce provides a fast popup order modal for store customers.

Key features include:
* One-click quick checkout popup on single product and shop pages
* Optional override for buy/checkout triggers while keeping standard cart workflows intact
* In-popup variation selection and optional variation-selection enforcement on product pages
* Low-stock urgency indicator and delivery time estimate banner
* Automatic WooCommerce shipping zone detection or manual delivery charge list
* Optional advance payment with transaction reference field
* Coupon validation supporting product, category, order limits, and per-customer phone usage limits
* Watchlist phone protection (warning badge in admin or order block)
* Optional alternative phone and preferred delivery time slot fields
* Incomplete order lead capture with search, filter, CSV export, and order conversion
* Optional webhook notifications for new orders and incomplete leads
* Full WooCommerce HPOS (High-Performance Order Storage) compatibility

== Installation ==

1. Upload the `hostlunex-popup-orders-for-woocommerce` folder to the `/wp-content/plugins/` directory, or install the plugin ZIP via the WordPress Plugins screen.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to **Quick Checkout** in the WordPress admin menu to configure buttons, delivery options, fields, and appearance.

== Frequently Asked Questions ==

= Does this plugin support WooCommerce HPOS? =
Yes, custom order table compatibility is declared for WooCommerce.

= Can I export incomplete leads? =
Yes, administrators can filter, export to CSV, convert to orders, or delete entries under **Quick Checkout > Incomplete Order Leads**.

== Changelog ==

= 4.4.1 =
* Updated the plugin identity and text domain for the WordPress.org submission.
* Declared the minimum PHP version in the plugin header.
* Moved admin layout CSS to a dedicated stylesheet loaded only on this plugin’s admin screens.

= 4.4.0 =
* Added delivery estimate banner and customizable trust line with live settings preview.
* Added phone watchlist with admin warning badge or submission blocking option.
* Added per-customer phone usage check for coupon `usage_limit_per_user`.
* Added optional alternative phone and preferred delivery time slot fields.
* Added optional webhook dispatch for new orders and incomplete leads.
