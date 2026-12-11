<?php
/**
 * Plugin Name: HostLunex Popup Orders for WooCommerce
 * Description: Compact quick checkout popup modal for WooCommerce with variation switcher, delivery zones, coupon checks, lead capture, and HPOS support.
 * Version:     4.4.1
 * Author:      HostLunex
 * Author URI:  https://hostlunex.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: hostlunex-popup-orders-for-woocommerce
 * Domain Path: /languages
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to: 9.5
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WQCP_VERSION', '4.4.1' );
define( 'WQCP_PLUGIN_FILE', __FILE__ );
define( 'WQCP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WQCP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

require_once WQCP_PLUGIN_DIR . 'includes/admin.php';
require_once WQCP_PLUGIN_DIR . 'includes/ajax.php';
require_once WQCP_PLUGIN_DIR . 'includes/frontend.php';
