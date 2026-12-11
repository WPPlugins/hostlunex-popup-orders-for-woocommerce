<?php
/**
 * Admin Settings, Live Preview, Order Badges, Incomplete Leads & Order Conversion Module
 *
 * @package WooQuickCheckoutPopup
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'wqcp_add_admin_menu' );

add_action( 'admin_enqueue_scripts', 'wqcp_admin_enqueue_assets' );
/**
 * Enqueue styles only on this plugin's own admin screens.
 *
 * @param string $hook_suffix Current admin page hook.
 */
function wqcp_admin_enqueue_assets( $hook_suffix ) {
	if ( ! current_user_can( 'manage_options' ) || empty( $_GET['page'] ) ) {
		return;
	}

	$page = sanitize_key( wp_unslash( $_GET['page'] ) );
	if ( ! in_array( $page, array( 'wqcp-settings', 'wqcp-leads' ), true ) ) {
		return;
	}

	wp_enqueue_style(
		'wqcp-admin-style',
		WQCP_PLUGIN_URL . 'assets/css/admin.css',
		array(),
		WQCP_VERSION
	);
}

/**
 * Register admin menu and incomplete leads submenu.
 */
function wqcp_add_admin_menu() {
	$leads           = get_option( 'wqcp_incomplete_leads', array() );
	$lead_count      = is_array( $leads ) ? count( $leads ) : 0;
	$leads_menu_html = $lead_count > 0
		? sprintf(
			/* translators: %d: number of incomplete leads */
			esc_html__( 'Incomplete Leads %s', 'hostlunex-popup-orders-for-woocommerce' ),
			'<span class="awaiting-mod">' . intval( $lead_count ) . '</span>'
		)
		: esc_html__( 'Incomplete Leads', 'hostlunex-popup-orders-for-woocommerce' );

	add_menu_page(
		esc_html__( 'Quick Checkout Settings', 'hostlunex-popup-orders-for-woocommerce' ),
		esc_html__( 'Quick Checkout', 'hostlunex-popup-orders-for-woocommerce' ),
		'manage_options',
		'wqcp-settings',
		'wqcp_settings_page_html',
		'dashicons-cart',
		56
	);

	add_submenu_page(
		'wqcp-settings',
		esc_html__( 'Incomplete Order Leads', 'hostlunex-popup-orders-for-woocommerce' ),
		$leads_menu_html,
		'manage_options',
		'wqcp-leads',
		'wqcp_leads_page_html'
	);
}

add_action( 'admin_init', 'wqcp_register_settings' );
/**
 * Register plugin settings with sanitization callbacks.
 */
function wqcp_register_settings() {
	$checkboxes = array(
		'wqcp_enable_plugin',
		'wqcp_override_default_btn',
		'wqcp_require_variation',
		'wqcp_enable_inpopup_variation',
		'wqcp_enable_stock_badge',
		'wqcp_enable_partial_payment',
		'wqcp_enable_lead_capture',
		'wqcp_show_on_single_product',
		'wqcp_show_on_shop',
		'wqcp_enable_note',
		'wqcp_enable_coupon',
		'wqcp_enable_related',
		'wqcp_enable_alt_phone',
		'wqcp_enable_delivery_slot',
		'wqcp_webhook_on_lead',
	);
	foreach ( $checkboxes as $field ) {
		register_setting(
			'wqcp_settings_group',
			$field,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'wqcp_sanitize_checkbox',
				'default'           => 0,
			)
		);
	}

	$int_fields = array(
		'wqcp_low_stock_threshold'   => 10,
		'wqcp_repeat_order_minutes'  => 5,
		'wqcp_partial_custom_amount' => 100,
	);
	foreach ( $int_fields as $field => $default_val ) {
		register_setting(
			'wqcp_settings_group',
			$field,
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => $default_val,
			)
		);
	}

	$text_fields = array(
		'wqcp_partial_payment_number',
		'wqcp_trust_badge_text',
		'wqcp_delivery_estimate_text',
		'wqcp_btn_text',
		'wqcp_popup_title',
		'wqcp_place_order_text',
	);
	foreach ( $text_fields as $field ) {
		register_setting(
			'wqcp_settings_group',
			$field,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
	}

	$textarea_fields = array(
		'wqcp_delivery_slots',
		'wqcp_blocked_phones',
		'wqcp_delivery_zones',
	);
	foreach ( $textarea_fields as $field ) {
		register_setting(
			'wqcp_settings_group',
			$field,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
			)
		);
	}

	register_setting(
		'wqcp_settings_group',
		'wqcp_partial_amount_type',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wqcp_sanitize_partial_type',
		)
	);
	register_setting(
		'wqcp_settings_group',
		'wqcp_blocked_phone_action',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wqcp_sanitize_watchlist_action',
		)
	);
	register_setting(
		'wqcp_settings_group',
		'wqcp_delivery_mode',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'wqcp_sanitize_delivery_mode',
		)
	);
	register_setting(
		'wqcp_settings_group',
		'wqcp_webhook_url',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		)
	);
	register_setting(
		'wqcp_settings_group',
		'wqcp_primary_color',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_hex_color',
		)
	);
	register_setting(
		'wqcp_settings_group',
		'wqcp_shadow_color',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_hex_color',
		)
	);
	register_setting(
		'wqcp_settings_group',
		'wqcp_title_color',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_hex_color',
		)
	);
}

/**
 * Sanitize checkbox value to 1 or 0.
 *
 * @param mixed $val Raw value.
 * @return int
 */
function wqcp_sanitize_checkbox( $val ) {
	return empty( $val ) ? 0 : 1;
}

/**
 * Sanitize partial payment mode.
 *
 * @param string $val Raw value.
 * @return string
 */
function wqcp_sanitize_partial_type( $val ) {
	return in_array( $val, array( 'delivery', 'fixed' ), true ) ? $val : 'delivery';
}

/**
 * Sanitize watchlist phone action.
 *
 * @param string $val Raw value.
 * @return string
 */
function wqcp_sanitize_watchlist_action( $val ) {
	return in_array( $val, array( 'warn', 'block' ), true ) ? $val : 'warn';
}

/**
 * Sanitize delivery source mode.
 *
 * @param string $val Raw value.
 * @return string
 */
function wqcp_sanitize_delivery_mode( $val ) {
	return in_array( $val, array( 'auto', 'manual' ), true ) ? $val : 'auto';
}

/**
 * Count today's popup orders.
 *
 * @return int
 */
function wqcp_count_todays_popup_orders() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return 0;
	}
	$today_start = current_time( 'Y-m-d 00:00:00' );
	$orders      = wc_get_orders(
		array(
			'limit'        => 100,
			'status'       => array( 'processing', 'completed', 'on-hold', 'pending' ),
			'date_created' => '>=' . $today_start,
			'return'       => 'objects',
		)
	);

	$count = 0;
	foreach ( $orders as $order ) {
		$source = $order->get_meta( '_wqcp_order_source', true );
		if ( ! empty( $source ) ) {
			$count++;
		}
	}
	return $count;
}

/**
 * Count previous orders for a normalized BD phone number.
 *
 * @param string $phone Raw phone string.
 * @return int
 */
function wqcp_get_phone_order_count_bd( $phone ) {
	if ( ! class_exists( 'WooCommerce' ) || empty( $phone ) ) {
		return 0;
	}
	$clean = preg_replace( '/\D/', '', (string) $phone );
	if ( strpos( $clean, '880' ) === 0 && strlen( $clean ) === 13 ) {
		$clean = '0' . substr( $clean, 3 );
	}
	if ( empty( $clean ) ) {
		return 0;
	}

	$orders = wc_get_orders(
		array(
			'limit'         => 50,
			'billing_phone' => $clean,
			'status'        => array( 'processing', 'completed', 'on-hold', 'pending', 'cancelled', 'refunded' ),
			'return'        => 'ids',
		)
	);

	return is_array( $orders ) ? count( $orders ) : 0;
}

add_filter( 'manage_woocommerce_page_wc-orders_columns', 'wqcp_add_order_source_column' );
add_filter( 'manage_edit-shop_order_columns', 'wqcp_add_order_source_column' );
/**
 * Add Quick Checkout info column to WooCommerce orders list.
 *
 * @param array $columns Existing columns.
 * @return array
 */
function wqcp_add_order_source_column( $columns ) {
	$new_cols = array();
	foreach ( $columns as $key => $label ) {
		$new_cols[ $key ] = $label;
		if ( 'order_status' === $key ) {
			$new_cols['wqcp_source'] = esc_html__( 'Quick Checkout', 'hostlunex-popup-orders-for-woocommerce' );
		}
	}
	if ( ! isset( $new_cols['wqcp_source'] ) ) {
		$new_cols['wqcp_source'] = esc_html__( 'Quick Checkout', 'hostlunex-popup-orders-for-woocommerce' );
	}
	return $new_cols;
}

add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'wqcp_render_order_source_column', 10, 2 );
add_action( 'manage_shop_order_posts_custom_column', 'wqcp_render_order_source_column', 10, 2 );
/**
 * Render badges in orders list column.
 *
 * @param string        $column     Column key.
 * @param WC_Order|int  $order_or_id Order object or ID.
 */
function wqcp_render_order_source_column( $column, $order_or_id ) {
	if ( 'wqcp_source' !== $column ) {
		return;
	}
	$order = is_object( $order_or_id ) ? $order_or_id : wc_get_order( intval( $order_or_id ) );
	if ( ! $order ) {
		return;
	}
	$source     = $order->get_meta( '_wqcp_order_source', true );
	$prev_count = intval( $order->get_meta( '_wqcp_previous_orders_count', true ) );
	$risk_flag  = $order->get_meta( '_wqcp_high_risk_phone', true );

	if ( ! empty( $source ) ) {
		echo '<span style="display:inline-block; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; padding:1px 6px; border-radius:4px; font-size:11px; font-weight:600;">' . esc_html( $source ) . '</span>';
	} else {
		echo '<span style="color:#94a3b8; font-size:11px;">' . esc_html__( 'Standard', 'hostlunex-popup-orders-for-woocommerce' ) . '</span>';
	}

	if ( $prev_count > 0 ) {
		echo '<div style="margin-top:3px;"><span style="display:inline-block; background:#dcfce7; color:#166534; border:1px solid #86efac; padding:1px 6px; border-radius:4px; font-size:10.5px; font-weight:600;">' . esc_html( sprintf( /* translators: %d: previous order count */ __( 'Repeat: %d', 'hostlunex-popup-orders-for-woocommerce' ), $prev_count ) ) . '</span></div>';
	}

	if ( '1' === $risk_flag ) {
		echo '<div style="margin-top:3px;"><span style="display:inline-block; background:#fee2e2; color:#b91c1c; border:1px solid #fca5a5; padding:1px 6px; border-radius:4px; font-size:10.5px; font-weight:700;">' . esc_html__( 'High Risk Phone', 'hostlunex-popup-orders-for-woocommerce' ) . '</span></div>';
	}
}

add_action( 'woocommerce_admin_order_data_after_billing_address', 'wqcp_render_order_detail_meta_badge' );
/**
 * Render Quick Checkout metadata summary on single order screen.
 *
 * @param WC_Order $order Order instance.
 */
function wqcp_render_order_detail_meta_badge( $order ) {
	if ( ! $order || ! is_object( $order ) ) {
		return;
	}
	$source     = $order->get_meta( '_wqcp_order_source', true );
	$prev_count = intval( $order->get_meta( '_wqcp_previous_orders_count', true ) );
	$adv_paid   = $order->get_meta( '_wqcp_advance_delivery_paid', true );
	$adv_trx    = $order->get_meta( '_wqcp_advance_trx_id', true );
	$alt_phone  = $order->get_meta( '_wqcp_alt_phone', true );
	$deliv_slot = $order->get_meta( '_wqcp_delivery_slot', true );
	$risk_flag  = $order->get_meta( '_wqcp_high_risk_phone', true );

	if ( ! $source && $prev_count <= 0 && '' === $adv_paid && ! $alt_phone && ! $deliv_slot && '1' !== $risk_flag ) {
		return;
	}

	echo '<div style="margin-top:10px; padding:8px 10px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:6px; font-size:12px;">';
	echo '<strong>' . esc_html__( 'Quick Checkout Info:', 'hostlunex-popup-orders-for-woocommerce' ) . '</strong><br>';
	if ( '1' === $risk_flag ) {
		echo '<span style="color:#b91c1c; font-weight:700;">' . esc_html__( 'Warning: Phone is in Blocked/Watchlist!', 'hostlunex-popup-orders-for-woocommerce' ) . '</span><br>';
	}
	if ( $source ) {
		echo esc_html__( 'Source:', 'hostlunex-popup-orders-for-woocommerce' ) . ' <strong>' . esc_html( $source ) . '</strong><br>';
	}
	if ( $prev_count > 0 ) {
		echo esc_html__( 'Previous Orders from Phone:', 'hostlunex-popup-orders-for-woocommerce' ) . ' <strong style="color:#15803d;">' . intval( $prev_count ) . '</strong><br>';
	}
	if ( $alt_phone ) {
		echo esc_html__( 'Alternative Phone:', 'hostlunex-popup-orders-for-woocommerce' ) . ' <strong>' . esc_html( $alt_phone ) . '</strong><br>';
	}
	if ( $deliv_slot ) {
		echo esc_html__( 'Preferred Delivery Time:', 'hostlunex-popup-orders-for-woocommerce' ) . ' <strong>' . esc_html( $deliv_slot ) . '</strong><br>';
	}
	if ( '' !== $adv_paid ) {
		echo esc_html__( 'Advance Paid:', 'hostlunex-popup-orders-for-woocommerce' ) . ' <strong>' . esc_html( $adv_paid ) . '</strong> (' . esc_html__( 'TrxID:', 'hostlunex-popup-orders-for-woocommerce' ) . ' <code>' . esc_html( $adv_trx ) . '</code>)';
	}
	echo '</div>';
}

add_action( 'admin_post_wqcp_export_leads_csv', 'wqcp_handle_export_leads_csv' );
/**
 * Export incomplete leads as UTF-8 CSV.
 */
function wqcp_handle_export_leads_csv() {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'wqcp_export_leads_nonce' ) ) {
		wp_die( esc_html__( 'Unauthorized request.', 'hostlunex-popup-orders-for-woocommerce' ) );
	}

	$leads = get_option( 'wqcp_incomplete_leads', array() );
	if ( ! is_array( $leads ) ) {
		$leads = array();
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=wqcp-incomplete-leads-' . gmdate( 'Y-m-d' ) . '.csv' );

	$csv_rows = array();
	$csv_rows[] = array( 'Time', 'Customer Name', 'Phone', 'Alternative Phone', 'Address', 'Items Summary', 'Previous Orders' );

	foreach ( $leads as $row ) {
		$phone_val  = isset( $row['phone'] ) ? (string) $row['phone'] : '';
		$past_cnt   = wqcp_get_phone_order_count_bd( $phone_val );
		$csv_rows[] = array(
			isset( $row['time'] ) ? (string) $row['time'] : '',
			isset( $row['name'] ) ? (string) $row['name'] : '',
			$phone_val,
			isset( $row['alt_phone'] ) ? (string) $row['alt_phone'] : '',
			isset( $row['address'] ) ? (string) $row['address'] : '',
			isset( $row['items_summary'] ) ? (string) $row['items_summary'] : '',
			$past_cnt,
		);
	}

	$csv_lines = array();
	foreach ( $csv_rows as $fields ) {
		$escaped_fields = array_map(
			function ( $val ) {
				$str = (string) $val;
				$str = str_replace( '"', '""', $str );
				return '"' . $str . '"';
			},
			$fields
		);
		$csv_lines[] = implode( ',', $escaped_fields );
	}

	$csv_payload = chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) . implode( "\r\n", $csv_lines ) . "\r\n";
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
	global $wp_filesystem;
	if ( $wp_filesystem ) {
		echo $csv_payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	} else {
		echo $csv_payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	exit;
}

add_action( 'admin_post_wqcp_convert_lead_to_order', 'wqcp_handle_convert_lead_to_order' );
/**
 * Convert an incomplete lead into a WooCommerce order.
 */
function wqcp_handle_convert_lead_to_order() {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'wqcp_convert_lead_nonce' ) ) {
		wp_die( esc_html__( 'Unauthorized request.', 'hostlunex-popup-orders-for-woocommerce' ) );
	}

	$lead_index = isset( $_POST['lead_index'] ) ? intval( $_POST['lead_index'] ) : -1;
	$leads      = get_option( 'wqcp_incomplete_leads', array() );
	if ( ! is_array( $leads ) || ! isset( $leads[ $lead_index ] ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=wqcp-leads&wqcp_msg=not_found' ) );
		exit;
	}

	$lead  = $leads[ $lead_index ];
	$order = wc_create_order();

	$items_data = isset( $lead['items_data'] ) && is_array( $lead['items_data'] ) ? $lead['items_data'] : array();
	foreach ( $items_data as $it ) {
		$pid  = isset( $it['id'] ) ? intval( $it['id'] ) : 0;
		$qty  = isset( $it['qty'] ) ? max( 1, intval( $it['qty'] ) ) : 1;
		$prod = wc_get_product( $pid );
		if ( $prod ) {
			$order->add_product( $prod, $qty );
		}
	}

	$phone_clean     = sanitize_text_field( $lead['phone'] ?? '' );
	$alt_phone_clean = sanitize_text_field( $lead['alt_phone'] ?? '' );
	$prev_orders     = wqcp_get_phone_order_count_bd( $phone_clean );

	$order->set_address(
		array(
			'first_name' => sanitize_text_field( $lead['name'] ?? 'Customer' ),
			'phone'      => $phone_clean,
			'address_1'  => sanitize_text_field( $lead['address'] ?? '' ),
			'country'    => 'BD',
		),
		'billing'
	);

	$order->set_address(
		array(
			'first_name' => sanitize_text_field( $lead['name'] ?? 'Customer' ),
			'address_1'  => sanitize_text_field( $lead['address'] ?? '' ),
			'country'    => 'BD',
		),
		'shipping'
	);

	if ( '' !== $alt_phone_clean ) {
		$order->update_meta_data( '_wqcp_alt_phone', $alt_phone_clean );
	}
	$order->update_meta_data( '_wqcp_order_source', 'Incomplete Lead Converted' );
	$order->update_meta_data( '_wqcp_previous_orders_count', intval( $prev_orders ) );
	$order->calculate_totals();
	$order->update_status( 'processing', 'Converted from Incomplete Lead (' . sanitize_text_field( $lead['items_summary'] ?? '' ) . ')' );

	unset( $leads[ $lead_index ] );
	update_option( 'wqcp_incomplete_leads', array_values( $leads ), false );

	wp_safe_redirect( admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ) );
	exit;
}

/**
 * Render Incomplete Order Leads admin page.
 */
function wqcp_leads_page_html() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( isset( $_GET['wqcp_clear_leads'] ) && '1' === $_GET['wqcp_clear_leads'] && check_admin_referer( 'wqcp_clear_leads_nonce' ) ) {
		delete_option( 'wqcp_incomplete_leads' );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'All incomplete leads have been cleared.', 'hostlunex-popup-orders-for-woocommerce' ) . '</p></div>';
	}

	if ( isset( $_GET['wqcp_delete_lead'] ) && check_admin_referer( 'wqcp_delete_lead_nonce' ) ) {
		$del_idx       = intval( $_GET['wqcp_delete_lead'] );
		$current_leads = get_option( 'wqcp_incomplete_leads', array() );
		if ( is_array( $current_leads ) && isset( $current_leads[ $del_idx ] ) ) {
			unset( $current_leads[ $del_idx ] );
			update_option( 'wqcp_incomplete_leads', array_values( $current_leads ), false );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Lead deleted.', 'hostlunex-popup-orders-for-woocommerce' ) . '</p></div>';
		}
	}

	$leads = get_option( 'wqcp_incomplete_leads', array() );
	if ( ! is_array( $leads ) ) {
		$leads = array();
	}

	$search_q    = isset( $_GET['wqcp_s'] ) ? sanitize_text_field( wp_unslash( $_GET['wqcp_s'] ) ) : '';
	$filter_type = isset( $_GET['wqcp_filter'] ) ? sanitize_key( wp_unslash( $_GET['wqcp_filter'] ) ) : 'all';

	$indexed_leads = array();
	foreach ( $leads as $orig_idx => $row ) {
		$phone_val = (string) ( $row['phone'] ?? '' );
		$alt_val   = (string) ( $row['alt_phone'] ?? '' );
		$name_val  = (string) ( $row['name'] ?? '' );
		$addr_val  = (string) ( $row['address'] ?? '' );
		$past_cnt  = wqcp_get_phone_order_count_bd( $phone_val );

		if ( 'repeat' === $filter_type && $past_cnt <= 0 ) {
			continue;
		}
		if ( 'new' === $filter_type && $past_cnt > 0 ) {
			continue;
		}
		if ( '' !== $search_q ) {
			$haystack = mb_strtolower( $phone_val . ' ' . $alt_val . ' ' . $name_val . ' ' . $addr_val );
			if ( false === mb_strpos( $haystack, mb_strtolower( $search_q ) ) ) {
				continue;
			}
		}

		$indexed_leads[] = array(
			'orig_idx'    => $orig_idx,
			'row'         => $row,
			'past_orders' => $past_cnt,
		);
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Incomplete Order Leads', 'hostlunex-popup-orders-for-woocommerce' ); ?></h1>
		<p><?php esc_html_e( 'Customers who entered contact details in the popup without completing checkout are listed here.', 'hostlunex-popup-orders-for-woocommerce' ); ?></p>

		<div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px; margin:12px 0;">
			<form method="get" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
				<input type="hidden" name="page" value="wqcp-leads">
				<input type="search" name="wqcp_s" value="<?php echo esc_attr( $search_q ); ?>" placeholder="<?php esc_attr_e( 'Search name, phone, address...', 'hostlunex-popup-orders-for-woocommerce' ); ?>" class="regular-text" style="max-width:240px;">
				<select name="wqcp_filter">
					<option value="all" <?php selected( $filter_type, 'all' ); ?>><?php esc_html_e( 'All Numbers', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
					<option value="repeat" <?php selected( $filter_type, 'repeat' ); ?>><?php esc_html_e( 'Repeat Customers Only', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
					<option value="new" <?php selected( $filter_type, 'new' ); ?>><?php esc_html_e( 'New Numbers Only', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'hostlunex-popup-orders-for-woocommerce' ); ?></button>
				<?php if ( '' !== $search_q || 'all' !== $filter_type ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wqcp-leads' ) ); ?>" class="button button-link"><?php esc_html_e( 'Reset', 'hostlunex-popup-orders-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</form>

			<?php if ( ! empty( $leads ) ) : ?>
				<div style="display:flex; gap:8px;">
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wqcp_export_leads_csv' ), 'wqcp_export_leads_nonce' ) ); ?>"
						class="button button-secondary"><?php esc_html_e( 'Export CSV', 'hostlunex-popup-orders-for-woocommerce' ); ?></a>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=wqcp-leads&wqcp_clear_leads=1' ), 'wqcp_clear_leads_nonce' ) ); ?>"
						class="button button-secondary"
						onclick="return confirm('<?php echo esc_js( __( 'Clear all saved leads?', 'hostlunex-popup-orders-for-woocommerce' ) ); ?>');"><?php esc_html_e( 'Clear All Leads', 'hostlunex-popup-orders-for-woocommerce' ); ?></a>
				</div>
			<?php endif; ?>
		</div>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th style="width:140px;"><?php esc_html_e( 'Time', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
					<th style="width:145px;"><?php esc_html_e( 'Customer Name', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
					<th style="width:160px;"><?php esc_html_e( 'Phone & History', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
					<th style="width:185px;"><?php esc_html_e( 'Address', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Product & Qty', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
					<th style="width:205px;"><?php esc_html_e( 'Actions', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $indexed_leads ) ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No leads found.', 'hostlunex-popup-orders-for-woocommerce' ); ?></td></tr>
				<?php else : ?>
					<?php
					foreach ( $indexed_leads as $entry ) :
						$idx         = $entry['orig_idx'];
						$row         = $entry['row'];
						$phone_val   = $row['phone'] ?? '';
						$alt_val     = $row['alt_phone'] ?? '';
						$past_orders = $entry['past_orders'];
						?>
						<tr>
							<td><?php echo esc_html( $row['time'] ?? '' ); ?></td>
							<td><strong><?php echo esc_html( $row['name'] ?? '' ); ?></strong></td>
							<td>
								<a href="tel:<?php echo esc_attr( $phone_val ); ?>"><?php echo esc_html( $phone_val ); ?></a>
								<?php if ( '' !== $alt_val ) : ?>
									<div style="font-size:11px; color:#475569;"><?php esc_html_e( 'Alt:', 'hostlunex-popup-orders-for-woocommerce' ); ?> <a href="tel:<?php echo esc_attr( $alt_val ); ?>"><?php echo esc_html( $alt_val ); ?></a></div>
								<?php endif; ?>
								<div style="margin-top:4px;">
									<?php if ( $past_orders > 0 ) : ?>
										<span style="display:inline-block; background:#dcfce7; color:#166534; border:1px solid #86efac; padding:1px 6px; border-radius:4px; font-size:11px; font-weight:600;">
											<?php echo esc_html( sprintf( /* translators: %d: previous order count */ __( 'Repeat: %d order(s)', 'hostlunex-popup-orders-for-woocommerce' ), intval( $past_orders ) ) ); ?>
										</span>
									<?php else : ?>
										<span style="display:inline-block; background:#f1f5f9; color:#475569; border:1px solid #cbd5e1; padding:1px 6px; border-radius:4px; font-size:11px; font-weight:600;">
											<?php esc_html_e( 'New Number', 'hostlunex-popup-orders-for-woocommerce' ); ?>
										</span>
									<?php endif; ?>
								</div>
							</td>
							<td><?php echo esc_html( $row['address'] ?: '—' ); ?></td>
							<td><?php echo esc_html( $row['items_summary'] ?? '' ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block; margin-right:4px;">
									<input type="hidden" name="action" value="wqcp_convert_lead_to_order">
									<input type="hidden" name="lead_index" value="<?php echo intval( $idx ); ?>">
									<?php wp_nonce_field( 'wqcp_convert_lead_nonce' ); ?>
									<button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Convert to Order', 'hostlunex-popup-orders-for-woocommerce' ); ?></button>
								</form>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=wqcp-leads&wqcp_delete_lead=' . intval( $idx ) ), 'wqcp_delete_lead_nonce' ) ); ?>"
									class="button button-small"
									onclick="return confirm('<?php echo esc_js( __( 'Delete this lead?', 'hostlunex-popup-orders-for-woocommerce' ) ); ?>');"><?php esc_html_e( 'Delete', 'hostlunex-popup-orders-for-woocommerce' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/**
 * Retrieve enabled WooCommerce shipping zone methods and flat costs.
 *
 * @return array
 */
function wqcp_get_auto_shipping_zones() {
	$zones_list = array();
	if ( class_exists( 'WC_Shipping_Zones' ) ) {
		$zones = WC_Shipping_Zones::get_zones();
		foreach ( $zones as $zone ) {
			$zone_name = $zone['zone_name'];
			if ( ! empty( $zone['shipping_methods'] ) ) {
				foreach ( $zone['shipping_methods'] as $method ) {
					if ( $method->is_enabled() ) {
						$cost         = isset( $method->instance_settings['cost'] ) ? floatval( $method->instance_settings['cost'] ) : 0;
						$zones_list[] = array(
							'name' => $zone_name . ' (' . $method->get_title() . ')',
							'cost' => $cost,
						);
					}
				}
			}
		}
		$default_zone = new WC_Shipping_Zone( 0 );
		foreach ( $default_zone->get_shipping_methods( true ) as $method ) {
			if ( $method->is_enabled() ) {
				$cost         = isset( $method->instance_settings['cost'] ) ? floatval( $method->instance_settings['cost'] ) : 0;
				$zones_list[] = array(
					'name' => $default_zone->get_zone_name() . ' (' . $method->get_title() . ')',
					'cost' => $cost,
				);
			}
		}
	}
	return $zones_list;
}

/**
 * Render settings page with live preview.
 */
function wqcp_settings_page_html() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$default_zones = "Inside Dhaka | 70\nOutside Dhaka | 130";
	$default_slots = "Any Time\nMorning (10am - 2pm)\nAfternoon (2pm - 6pm)\nEvening (6pm - 9pm)";

	$delivery_mode      = get_option( 'wqcp_delivery_mode', 'auto' );
	$auto_zones         = wqcp_get_auto_shipping_zones();
	$today_orders       = wqcp_count_todays_popup_orders();
	$leads              = get_option( 'wqcp_incomplete_leads', array() );
	$pending_leads      = is_array( $leads ) ? count( $leads ) : 0;
	$btn_text           = get_option( 'wqcp_btn_text', 'Order Now' );
	$popup_title        = get_option( 'wqcp_popup_title', 'Complete the Form to Order' );
	$order_text         = get_option( 'wqcp_place_order_text', 'Place Order' );
	$primary_color      = get_option( 'wqcp_primary_color', '#f59e0b' );
	$shadow_color       = get_option( 'wqcp_shadow_color', '#b45309' );
	$title_color        = get_option( 'wqcp_title_color', '#1d4ed8' );
	$partial_type       = get_option( 'wqcp_partial_amount_type', 'delivery' );
	$partial_custom_amt = get_option( 'wqcp_partial_custom_amount', 100 );
	$blocked_action     = get_option( 'wqcp_blocked_phone_action', 'warn' );
	$trust_badge_text   = get_option( 'wqcp_trust_badge_text', '100% Secure Order • Pay on Delivery Available' );
	$delivery_est_text  = get_option( 'wqcp_delivery_estimate_text', 'Estimated delivery: 1-2 days inside city, 2-4 days outside' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Quick Checkout Popup Settings', 'hostlunex-popup-orders-for-woocommerce' ); ?></h1>
		<div style="display:flex; gap:14px; margin:12px 0 18px; flex-wrap:wrap;">
			<div style="background:#fff; border:1px solid #dcdcde; border-left:4px solid #16a34a; padding:10px 16px; border-radius:4px;">
				<div style="font-size:12px; color:#646970;"><?php esc_html_e( "Today's Popup Orders", 'hostlunex-popup-orders-for-woocommerce' ); ?></div>
				<div style="font-size:20px; font-weight:700; color:#1d2327;"><?php echo intval( $today_orders ); ?></div>
			</div>
			<div style="background:#fff; border:1px solid #dcdcde; border-left:4px solid #ea580c; padding:10px 16px; border-radius:4px;">
				<div style="font-size:12px; color:#646970;"><?php esc_html_e( 'Pending Incomplete Leads', 'hostlunex-popup-orders-for-woocommerce' ); ?></div>
				<div style="font-size:20px; font-weight:700; color:#1d2327;"><?php echo intval( $pending_leads ); ?></div>
			</div>
		</div>


		<div class="wqcp-settings-layout">
			<div class="wqcp-settings-main">
			<form method="post" action="options.php" id="wqcpSettingsForm">
				<?php settings_fields( 'wqcp_settings_group' ); ?>

				<h2 class="title"><?php esc_html_e( '1. Active / Deactive & Smart Conversion Controls', 'hostlunex-popup-orders-for-woocommerce' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Plugin Status', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="wqcp_enable_plugin" value="1" <?php checked( 1, get_option( 'wqcp_enable_plugin', 1 ) ); ?> /> <strong><?php esc_html_e( 'Enable Quick Checkout Popup', 'hostlunex-popup-orders-for-woocommerce' ); ?></strong></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Override Order / Buy / Checkout Buttons', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="wqcp_override_default_btn" value="1" <?php checked( 1, get_option( 'wqcp_override_default_btn', 1 ) ); ?> /> <?php esc_html_e( 'Open popup on Order Now / Buy Now / Checkout buttons (excluding standard Add to Cart)', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Variable Product Options', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label style="display:block; margin-bottom:6px;">
								<input type="checkbox" name="wqcp_enable_inpopup_variation" value="1" <?php checked( 1, get_option( 'wqcp_enable_inpopup_variation', 1 ) ); ?> />
								<strong><?php esc_html_e( 'Show variation dropdown inside popup', 'hostlunex-popup-orders-for-woocommerce' ); ?></strong>
							</label>
							<label style="display:block;">
								<input type="checkbox" name="wqcp_require_variation" value="1" <?php checked( 1, get_option( 'wqcp_require_variation', 0 ) ); ?> />
								<?php esc_html_e( 'Prompt customer to select variation on product page before opening popup', 'hostlunex-popup-orders-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Low-Stock Urgency Badge', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="wqcp_enable_stock_badge" value="1" <?php checked( 1, get_option( 'wqcp_enable_stock_badge', 1 ) ); ?> /> <?php esc_html_e( 'Show low-stock badge in popup', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
							&nbsp; <?php esc_html_e( 'Threshold:', 'hostlunex-popup-orders-for-woocommerce' ); ?>
							<input type="number" min="1" max="100" name="wqcp_low_stock_threshold" value="<?php echo esc_attr( get_option( 'wqcp_low_stock_threshold', 10 ) ); ?>" class="small-text" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Advance Payment / Partial Delivery', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label style="display:block; margin-bottom:8px;">
								<input type="checkbox" name="wqcp_enable_partial_payment" value="1" <?php checked( 1, get_option( 'wqcp_enable_partial_payment', 0 ) ); ?> />
								<?php esc_html_e( 'Enable advance payment option with transaction ID field', 'hostlunex-popup-orders-for-woocommerce' ); ?>
							</label>
							<div style="margin-bottom:8px;">
								<label style="margin-right:10px;"><?php esc_html_e( 'Advance Mode:', 'hostlunex-popup-orders-for-woocommerce' ); ?>
									<select name="wqcp_partial_amount_type">
										<option value="delivery" <?php selected( $partial_type, 'delivery' ); ?>><?php esc_html_e( 'Full Delivery Charge', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
										<option value="fixed" <?php selected( $partial_type, 'fixed' ); ?>><?php esc_html_e( 'Fixed Custom Amount', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
									</select>
								</label>
								<label><?php esc_html_e( 'Fixed Amount:', 'hostlunex-popup-orders-for-woocommerce' ); ?>
									<input type="number" min="0" step="1" name="wqcp_partial_custom_amount" value="<?php echo esc_attr( $partial_custom_amt ); ?>" class="small-text" />
								</label>
							</div>
							<input type="text" name="wqcp_partial_payment_number" value="<?php echo esc_attr( get_option( 'wqcp_partial_payment_number', 'Mobile Wallet: 017XXXXXXXX' ) ); ?>" class="regular-text" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Incomplete Order Lead Capture', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="wqcp_enable_lead_capture" value="1" <?php checked( 1, get_option( 'wqcp_enable_lead_capture', 1 ) ); ?> /> <?php esc_html_e( 'Save contact details to Incomplete Leads when checkout is abandoned', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Repeat Order Cooldown (minutes)', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<input type="number" min="0" max="1440" name="wqcp_repeat_order_minutes" value="<?php echo esc_attr( get_option( 'wqcp_repeat_order_minutes', 5 ) ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Set to 0 to disable cooldown per phone number.', 'hostlunex-popup-orders-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show Trigger Button', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label style="display:block; margin-bottom:6px;"><input type="checkbox" name="wqcp_show_on_single_product" value="1" <?php checked( 1, get_option( 'wqcp_show_on_single_product', 1 ) ); ?> /> <?php esc_html_e( 'Display button on single product pages', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
							<label style="display:block;"><input type="checkbox" name="wqcp_show_on_shop" value="1" <?php checked( 1, get_option( 'wqcp_show_on_shop', 1 ) ); ?> /> <?php esc_html_e( 'Display button on shop / archive pages', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Form Sections & Optional Fields', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label style="display:block; margin-bottom:6px;"><input type="checkbox" name="wqcp_enable_alt_phone" value="1" <?php checked( 1, get_option( 'wqcp_enable_alt_phone', 0 ) ); ?> /> <?php esc_html_e( 'Show Alternative Phone field', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
							<label style="display:block; margin-bottom:6px;"><input type="checkbox" name="wqcp_enable_delivery_slot" value="1" <?php checked( 1, get_option( 'wqcp_enable_delivery_slot', 0 ) ); ?> /> <?php esc_html_e( 'Show Preferred Delivery Time Slot selector', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
							<label style="display:block; margin-bottom:6px;"><input type="checkbox" name="wqcp_enable_note" value="1" <?php checked( 1, get_option( 'wqcp_enable_note', 1 ) ); ?> /> <?php esc_html_e( 'Show Customer Note field', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
							<label style="display:block; margin-bottom:6px;"><input type="checkbox" name="wqcp_enable_coupon" value="1" <?php checked( 1, get_option( 'wqcp_enable_coupon', 1 ) ); ?> /> <?php esc_html_e( 'Show Coupon Code box', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
							<label style="display:block;"><input type="checkbox" name="wqcp_enable_related" value="1" <?php checked( 1, get_option( 'wqcp_enable_related', 0 ) ); ?> /> <?php esc_html_e( 'Show related product suggestion', 'hostlunex-popup-orders-for-woocommerce' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Delivery Time Slots', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<textarea name="wqcp_delivery_slots" rows="4" cols="45" class="regular-text"><?php echo esc_textarea( get_option( 'wqcp_delivery_slots', $default_slots ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter one time slot per line.', 'hostlunex-popup-orders-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>

				<hr>
				<h2 class="title"><?php esc_html_e( '2. Delivery Charge & Estimate Options', 'hostlunex-popup-orders-for-woocommerce' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Delivery Source Mode', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<select name="wqcp_delivery_mode">
								<option value="auto" <?php selected( $delivery_mode, 'auto' ); ?>><?php esc_html_e( 'Auto from WooCommerce Shipping Zones', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
								<option value="manual" <?php selected( $delivery_mode, 'manual' ); ?>><?php esc_html_e( 'Custom Manual List', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
							</select>
							<?php if ( ! empty( $auto_zones ) ) : ?>
								<p class="description"><?php esc_html_e( 'Detected zones:', 'hostlunex-popup-orders-for-woocommerce' ); ?> <strong><?php echo esc_html( implode( ', ', array_map( function ( $z ) { return $z['name'] . ' (' . $z['cost'] . ')'; }, $auto_zones ) ) ); ?></strong></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Manual Delivery Zones', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<textarea name="wqcp_delivery_zones" rows="4" cols="45" class="regular-text"><?php echo esc_textarea( get_option( 'wqcp_delivery_zones', $default_zones ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One per line using format: Zone Name | Cost', 'hostlunex-popup-orders-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Delivery Estimate Banner', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<input type="text" name="wqcp_delivery_estimate_text" value="<?php echo esc_attr( $delivery_est_text ); ?>" class="large-text" />
							<p class="description"><?php esc_html_e( 'Leave blank to hide delivery estimate text.', 'hostlunex-popup-orders-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>

				<hr>
				<h2 class="title"><?php esc_html_e( '3. Fraud / Watchlist Phone Protection & Webhook', 'hostlunex-popup-orders-for-woocommerce' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Blocked / High-Risk Numbers', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<textarea name="wqcp_blocked_phones" rows="3" cols="45" class="regular-text"><?php echo esc_textarea( get_option( 'wqcp_blocked_phones', '' ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Enter one phone number per line.', 'hostlunex-popup-orders-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Action for Watchlist Numbers', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<select name="wqcp_blocked_phone_action">
								<option value="warn" <?php selected( $blocked_action, 'warn' ); ?>><?php esc_html_e( 'Allow Order & Show High-Risk Warning Badge in Admin', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
								<option value="block" <?php selected( $blocked_action, 'block' ); ?>><?php esc_html_e( 'Block Order Submission Immediately', 'hostlunex-popup-orders-for-woocommerce' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Order / Lead Webhook URL', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<input type="url" name="wqcp_webhook_url" value="<?php echo esc_attr( get_option( 'wqcp_webhook_url', '' ) ); ?>" class="large-text" placeholder="https://example.com/webhook" />
							<label style="display:block; margin-top:6px;">
								<input type="checkbox" name="wqcp_webhook_on_lead" value="1" <?php checked( 1, get_option( 'wqcp_webhook_on_lead', 0 ) ); ?> />
								<?php esc_html_e( 'Also send JSON payload when a new Incomplete Lead is captured', 'hostlunex-popup-orders-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<hr>
				<h2 class="title"><?php esc_html_e( '4. Text, Trust Line & Color Settings', 'hostlunex-popup-orders-for-woocommerce' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Trigger Button Text', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td><input type="text" name="wqcp_btn_text" value="<?php echo esc_attr( $btn_text ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Popup Header Title', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td><input type="text" name="wqcp_popup_title" value="<?php echo esc_attr( $popup_title ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Submit Button Text', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td><input type="text" name="wqcp_place_order_text" value="<?php echo esc_attr( $order_text ); ?>" class="regular-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Bottom Trust Badge Text', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td><input type="text" name="wqcp_trust_badge_text" value="<?php echo esc_attr( $trust_badge_text ); ?>" class="large-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Colors', 'hostlunex-popup-orders-for-woocommerce' ); ?></th>
						<td>
							<label style="display:inline-block; margin:0 15px 8px 0;"><?php esc_html_e( 'Header Title Color:', 'hostlunex-popup-orders-for-woocommerce' ); ?> <input type="color" name="wqcp_title_color" value="<?php echo esc_attr( $title_color ); ?>" /></label>
							<label style="display:inline-block; margin:0 15px 8px 0;"><?php esc_html_e( 'Button Color:', 'hostlunex-popup-orders-for-woocommerce' ); ?> <input type="color" name="wqcp_primary_color" value="<?php echo esc_attr( $primary_color ); ?>" /></label>
							<label style="display:inline-block; margin-bottom:8px;"><?php esc_html_e( 'Button Bottom Shadow:', 'hostlunex-popup-orders-for-woocommerce' ); ?> <input type="color" name="wqcp_shadow_color" value="<?php echo esc_attr( $shadow_color ); ?>" /></label>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save All Settings', 'hostlunex-popup-orders-for-woocommerce' ) ); ?>
			</form>
			</div>

			<div class="wqcp-preview-card">
				<h2 style="margin-top:0; font-size:15px;"><?php esc_html_e( 'Quick Summary', 'hostlunex-popup-orders-for-woocommerce' ); ?></h2>
				<p style="font-size:12px; color:#646970; margin-top:0;"><?php esc_html_e( 'Save changes to update button text, header title, and colors across the store.', 'hostlunex-popup-orders-for-woocommerce' ); ?></p>

				<div style="margin-bottom:14px;">
					<div style="font-size:11px; font-weight:600; color:#646970; margin-bottom:6px;"><?php esc_html_e( 'Trigger Button:', 'hostlunex-popup-orders-for-woocommerce' ); ?></div>
					<button type="button" style="background:<?php echo esc_attr( $primary_color ); ?>; color:#fff; border:none; padding:10px 16px; border-radius:8px; font-weight:700; font-size:14px; width:100%; box-shadow:0 4px 0 <?php echo esc_attr( $shadow_color ); ?>; cursor:default;">
						<?php echo esc_html( $btn_text ); ?>
					</button>
				</div>

				<div style="border:1px solid #e2e8f0; border-radius:10px; padding:14px; background:#f8fafc;">
					<div style="text-align:center; font-weight:800; font-size:15px; color:<?php echo esc_attr( $title_color ); ?>; margin-bottom:8px;">
						<?php echo esc_html( $popup_title ); ?>
					</div>
					<div style="text-align:center; font-size:11px; color:#64748b;">
						<?php echo esc_html( $trust_badge_text ); ?>
					</div>
				</div>
			</div>
		</div>
	</div>
	<?php
}
