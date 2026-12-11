<?php
/**
 * AJAX Handlers: Nonce Refresh, Variation Resolution, Cart/Product Fetch, Per-Customer+Category+Product Coupon Validation, Fraud Check, Webhook, Lead Capture & Order Creation
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_wqcp_refresh_nonce', 'wqcp_refresh_nonce');
add_action('wp_ajax_nopriv_wqcp_refresh_nonce', 'wqcp_refresh_nonce');
function wqcp_refresh_nonce() {
    wp_send_json_success([
        'nonce' => wp_create_nonce('wqcp_ajax_nonce')
    ]);
}

function wqcp_clean_phone_bd($raw) {
    $digits = preg_replace('/\D/', '', (string) $raw);
    if (strpos($digits, '880') === 0 && strlen($digits) === 13) {
        $digits = '0' . substr($digits, 3);
    }
    return $digits;
}

function wqcp_is_phone_in_watchlist($phone) {
    $clean = wqcp_clean_phone_bd($phone);
    if ($clean === '') {
        return false;
    }
    $raw_list = (string) get_option('wqcp_blocked_phones', '');
    if (trim($raw_list) === '') {
        return false;
    }
    $lines = preg_split('/\r\n|\r|\n/', $raw_list);
    foreach ($lines as $line) {
        $entry = wqcp_clean_phone_bd(trim($line));
        if ($entry !== '' && $entry === $clean) {
            return true;
        }
    }
    return false;
}

function wqcp_send_webhook_notification($event_type, $payload) {
    $webhook_url = trim((string) get_option('wqcp_webhook_url', ''));
    if ($webhook_url === '' || !filter_var($webhook_url, FILTER_VALIDATE_URL)) {
        return;
    }
    wp_remote_post($webhook_url, [
        'timeout'  => 5,
        'blocking' => false,
        'headers'  => ['Content-Type' => 'application/json; charset=utf-8'],
        'body'     => wp_json_encode([
            'event'     => $event_type,
            'site_url'  => home_url(),
            'timestamp' => current_time('mysql'),
            'data'      => $payload
        ])
    ]);
}

function wqcp_build_variations_list($parent_product) {
    $list = [];
    if (!$parent_product || !$parent_product->is_type('variable')) {
        return $list;
    }

    foreach ($parent_product->get_children() as $child_id) {
        $v = wc_get_product($child_id);
        if (!$v || !$v->is_purchasable() || !$v->is_in_stock()) {
            continue;
        }
        $label = wc_get_formatted_variation($v, true, false, false);
        if (!$label) {
            $label = $v->get_name();
        }
        $img = wp_get_attachment_image_url($v->get_image_id(), 'thumbnail')
            ?: wp_get_attachment_image_url($parent_product->get_image_id(), 'thumbnail')
            ?: wc_placeholder_img_src();

        $list[] = [
            'id'        => $v->get_id(),
            'name'      => $v->get_name(),
            'label'     => $label,
            'price'     => floatval($v->get_price()),
            'image'     => $img,
            'stock_qty' => $v->managing_stock() ? $v->get_stock_quantity() : null
        ];
    }
    return $list;
}

function wqcp_resolve_target_product($product, $selected_attrs = []) {
    if (!$product || !$product->is_type('variable')) {
        return $product;
    }

    if (!empty($selected_attrs) && is_array($selected_attrs)) {
        $data_store = WC_Data_Store::load('product');
        $matched_id = $data_store->find_matching_product_variation($product, $selected_attrs);
        if ($matched_id) {
            $matched_var = wc_get_product($matched_id);
            if ($matched_var) {
                return $matched_var;
            }
        }
    }

    $children = $product->get_children();
    foreach ($children as $child_id) {
        $var_prod = wc_get_product($child_id);
        if ($var_prod && $var_prod->is_purchasable() && $var_prod->is_in_stock()) {
            return $var_prod;
        }
    }

    if (!empty($children)) {
        $first_var = wc_get_product($children[0]);
        if ($first_var) {
            return $first_var;
        }
    }

    return $product;
}

add_action('wp_ajax_wqcp_get_product_data', 'wqcp_get_product_data');
add_action('wp_ajax_nopriv_wqcp_get_product_data', 'wqcp_get_product_data');
function wqcp_get_product_data() {
    check_ajax_referer('wqcp_ajax_nonce', 'nonce');

    $product_id     = intval($_POST['product_id'] ?? 0);
    $product_slug   = isset( $_POST['product_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['product_slug'] ) ) : '';
    $selected_attrs = isset( $_POST['selected_attrs'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['selected_attrs'] ) ), true ) : array();
    $product        = null;

    if ($product_id > 0) {
        $product = wc_get_product($product_id);
    }
    if (!$product && !empty($product_slug)) {
        $post_obj = get_page_by_path($product_slug, OBJECT, 'product');
        if ($post_obj) {
            $product_id = $post_obj->ID;
            $product = wc_get_product($product_id);
        }
    }
    if (!$product) {
        wp_send_json_error('Product not found');
    }

    $parent_product   = $product->is_type('variation') ? wc_get_product($product->get_parent_id()) : $product;
    $resolved_product = wqcp_resolve_target_product($product, is_array($selected_attrs) ? $selected_attrs : []);
    $resolved_id      = $resolved_product->get_id();

    $image = wp_get_attachment_image_url($resolved_product->get_image_id(), 'thumbnail')
        ?: wp_get_attachment_image_url($product->get_image_id(), 'thumbnail')
        ?: wc_placeholder_img_src();

    $meta = $resolved_product->is_type('variation')
        ? wc_get_formatted_variation($resolved_product, true, false, false)
        : '';

    $variations_list = ($parent_product && $parent_product->is_type('variable'))
        ? wqcp_build_variations_list($parent_product)
        : [];

    $stock_qty = $resolved_product->managing_stock() ? $resolved_product->get_stock_quantity() : null;

    $related_html = '';
    if (get_option('wqcp_enable_related', 0)) {
        $parent_id = $resolved_product->is_type('variation') ? $resolved_product->get_parent_id() : $resolved_id;
        $related_ids = wc_get_related_products($parent_id, 1);
        if (!empty($related_ids)) {
            $rel_prod = wc_get_product($related_ids[0]);
            if ($rel_prod) {
                $rel_img = wp_get_attachment_image_url($rel_prod->get_image_id(), 'thumbnail') ?: wc_placeholder_img_src();
                $related_html = '<div class="wqcp-related-item">
                    <img src="' . esc_url($rel_img) . '">
                    <div style="flex:1;">
                        <div style="font-size:12px; font-weight:600; color:#111827;">' . esc_html($rel_prod->get_name()) . '</div>
                        <div style="font-size:12px; font-weight:700; color:#16a34a;">' . esc_html($rel_prod->get_price()) . esc_html(get_woocommerce_currency_symbol()) . '</div>
                    </div>
                    <a href="' . esc_url($rel_prod->get_permalink()) . '" style="font-size:11px; padding:3px 8px; border:1px dashed #9ca3af; border-radius:4px; color:#374151; text-decoration:none;">View</a>
                </div>';
            }
        }
    }

    wp_send_json_success([
        'id'         => $resolved_id,
        'name'       => $resolved_product->get_name(),
        'price'      => $resolved_product->get_price(),
        'image'      => $image,
        'meta'       => $meta,
        'stock_qty'  => $stock_qty,
        'variations' => $variations_list,
        'related'    => $related_html
    ]);
}

add_action('wp_ajax_wqcp_get_cart_items', 'wqcp_get_cart_items');
add_action('wp_ajax_nopriv_wqcp_get_cart_items', 'wqcp_get_cart_items');
function wqcp_get_cart_items() {
    check_ajax_referer('wqcp_ajax_nonce', 'nonce');
    if (!WC()->cart || WC()->cart->is_empty()) {
        wp_send_json_success(['items' => []]);
    }
    $items = [];
    foreach (WC()->cart->get_cart() as $cart_item) {
        $prod_id = !empty($cart_item['variation_id']) ? intval($cart_item['variation_id']) : intval($cart_item['product_id']);
        $product = wc_get_product($prod_id);
        if (!$product) {
            continue;
        }
        $parent_product = $product->is_type('variation') ? wc_get_product($product->get_parent_id()) : $product;
        $image = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: wc_placeholder_img_src();
        $meta = $product->is_type('variation') ? wc_get_formatted_variation($product, true, false, false) : '';
        $items[] = [
            'id'         => $prod_id,
            'name'       => $product->get_name(),
            'price'      => floatval($product->get_price()),
            'qty'        => max(1, intval($cart_item['quantity'])),
            'image'      => $image,
            'meta'       => $meta,
            'stock_qty'  => $product->managing_stock() ? $product->get_stock_quantity() : null,
            'variations' => ($parent_product && $parent_product->is_type('variable')) ? wqcp_build_variations_list($parent_product) : []
        ];
    }
    wp_send_json_success(['items' => $items]);
}

function wqcp_get_product_category_ids_for_coupon($pid) {
    $prod = wc_get_product(intval($pid));
    if (!$prod) {
        return [];
    }
    $target_id = $prod->is_type('variation') ? intval($prod->get_parent_id()) : intval($prod->get_id());
    $terms = get_the_terms($target_id, 'product_cat');
    if (!$terms || is_wp_error($terms)) {
        return [];
    }
    return array_map(function($t) { return intval($t->term_id); }, $terms);
}

function wqcp_count_coupon_uses_by_phone($code, $phone) {
    $clean_phone = wqcp_clean_phone_bd($phone);
    if ($clean_phone === '' || !class_exists('WooCommerce')) {
        return 0;
    }
    $orders = wc_get_orders([
        'limit'         => 100,
        'billing_phone' => $clean_phone,
        'status'        => ['processing', 'completed', 'on-hold', 'pending'],
        'return'        => 'objects'
    ]);
    $used = 0;
    $target_code = wc_format_coupon_code($code);
    foreach ($orders as $ord) {
        foreach ($ord->get_coupon_codes() as $c_code) {
            if (wc_format_coupon_code($c_code) === $target_code) {
                $used++;
            }
        }
    }
    return $used;
}

function wqcp_calculate_valid_coupon_discount($code, $subtotal, $item_ids = [], $customer_phone = '') {
    $code = wc_format_coupon_code($code);
    $subtotal = max(0, floatval($subtotal));
    if (empty($code) || $subtotal <= 0) {
        return ['valid' => false, 'discount' => 0, 'message' => 'Invalid coupon code!'];
    }

    $coupon = new WC_Coupon($code);
    if (!$coupon->get_id()) {
        return ['valid' => false, 'discount' => 0, 'message' => 'Invalid coupon code!'];
    }

    $expiry = $coupon->get_date_expires();
    if ($expiry && time() > $expiry->getTimestamp()) {
        return ['valid' => false, 'discount' => 0, 'message' => 'This coupon has expired!'];
    }

    $usage_limit = $coupon->get_usage_limit();
    if ($usage_limit > 0 && $coupon->get_usage_count() >= $usage_limit) {
        return ['valid' => false, 'discount' => 0, 'message' => 'Coupon usage limit reached!'];
    }

    $per_user_limit = $coupon->get_usage_limit_per_user();
    if ($per_user_limit > 0 && $customer_phone !== '') {
        $phone_uses = wqcp_count_coupon_uses_by_phone($code, $customer_phone);
        if ($phone_uses >= $per_user_limit) {
            return ['valid' => false, 'discount' => 0, 'message' => 'You have already reached the usage limit for this coupon!'];
        }
    }

    $min_amount = floatval($coupon->get_minimum_amount());
    if ($min_amount > 0 && $subtotal < $min_amount) {
        return ['valid' => false, 'discount' => 0, 'message' => 'Minimum order amount ' . number_format($min_amount, 2) . ' required!'];
    }

    $max_amount = floatval($coupon->get_maximum_amount());
    if ($max_amount > 0 && $subtotal > $max_amount) {
        return ['valid' => false, 'discount' => 0, 'message' => 'Maximum order limit exceeded for this coupon!'];
    }

    $included_ids = $coupon->get_product_ids();
    $excluded_ids = $coupon->get_excluded_product_ids();
    $included_cats = $coupon->get_product_categories();
    $excluded_cats = $coupon->get_excluded_product_categories();

    if (!empty($item_ids) && is_array($item_ids)) {
        if (!empty($included_ids)) {
            $has_included = false;
            foreach ($item_ids as $pid) {
                if (in_array(intval($pid), $included_ids, true)) {
                    $has_included = true;
                    break;
                }
            }
            if (!$has_included) {
                return ['valid' => false, 'discount' => 0, 'message' => 'Coupon is not valid for selected product(s)!'];
            }
        }
        if (!empty($excluded_ids)) {
            foreach ($item_ids as $pid) {
                if (in_array(intval($pid), $excluded_ids, true)) {
                    return ['valid' => false, 'discount' => 0, 'message' => 'Coupon cannot be applied to excluded product(s)!'];
                }
            }
        }

        if (!empty($included_cats) || !empty($excluded_cats)) {
            $item_cat_ids = [];
            foreach ($item_ids as $pid) {
                $item_cat_ids = array_merge($item_cat_ids, wqcp_get_product_category_ids_for_coupon($pid));
            }
            $item_cat_ids = array_unique($item_cat_ids);

            if (!empty($included_cats)) {
                $matched_inc_cat = array_intersect($item_cat_ids, array_map('intval', $included_cats));
                if (empty($matched_inc_cat)) {
                    return ['valid' => false, 'discount' => 0, 'message' => 'Coupon is not valid for this product category!'];
                }
            }
            if (!empty($excluded_cats)) {
                $matched_exc_cat = array_intersect($item_cat_ids, array_map('intval', $excluded_cats));
                if (!empty($matched_exc_cat)) {
                    return ['valid' => false, 'discount' => 0, 'message' => 'Coupon is excluded for this product category!'];
                }
            }
        }
    }

    $discount_type = $coupon->get_discount_type();
    $amount = floatval($coupon->get_amount());

    if ($discount_type === 'percent') {
        $discount = ($subtotal * $amount) / 100;
    } else {
        $discount = $amount;
    }

    $discount = min($subtotal, max(0, round($discount, 2)));
    return [
        'valid'    => true,
        'discount' => $discount,
        'coupon'   => $coupon,
        'message'  => 'Applied! Discount: ' . number_format($discount, 2) . wp_specialchars_decode(get_woocommerce_currency_symbol(), ENT_QUOTES)
    ];
}

add_action('wp_ajax_wqcp_apply_coupon', 'wqcp_apply_coupon');
add_action('wp_ajax_nopriv_wqcp_apply_coupon', 'wqcp_apply_coupon');
function wqcp_apply_coupon() {
    check_ajax_referer('wqcp_ajax_nonce', 'nonce');
    $code = isset( $_POST['coupon'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon'] ) ) : '';
    $subtotal = max(0, floatval($_POST['subtotal'] ?? 0));
    $phone = isset( $_POST['phone'] ) ? wqcp_clean_phone_bd( sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '';
    $item_ids = isset( $_POST['item_ids'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['item_ids'] ) ), true ) : array();
    if (!is_array($item_ids)) $item_ids = [];
    $result = wqcp_calculate_valid_coupon_discount($code, $subtotal, $item_ids, $phone);

    if (!$result['valid']) {
        wp_send_json_error($result['message']);
    }

    wp_send_json_success([
        'discount' => $result['discount'],
        'message'  => $result['message']
    ]);
}

add_action('wp_ajax_wqcp_save_incomplete_lead', 'wqcp_save_incomplete_lead');
add_action('wp_ajax_nopriv_wqcp_save_incomplete_lead', 'wqcp_save_incomplete_lead');
function wqcp_save_incomplete_lead() {
    check_ajax_referer('wqcp_ajax_nonce', 'nonce');
    if (!get_option('wqcp_enable_lead_capture', 1)) {
        wp_send_json_success();
    }

    $name       = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
    $phone      = isset( $_POST['phone'] ) ? wqcp_clean_phone_bd( sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '';
    $alt_phone  = isset( $_POST['alt_phone'] ) ? wqcp_clean_phone_bd( sanitize_text_field( wp_unslash( $_POST['alt_phone'] ) ) ) : '';
    $address    = isset( $_POST['address'] ) ? sanitize_text_field( wp_unslash( $_POST['address'] ) ) : '';
    $summary    = isset( $_POST['items_summary'] ) ? sanitize_text_field( wp_unslash( $_POST['items_summary'] ) ) : '';
    $items_data = isset( $_POST['items_data'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['items_data'] ) ), true ) : array();
    if (!is_array($items_data)) {
        $items_data = [];
    }

    if (empty($name) || !preg_match('/^01[3-9]\d{8}$/', $phone)) {
        wp_send_json_error();
    }

    $leads = get_option('wqcp_incomplete_leads', []);
    if (!is_array($leads)) {
        $leads = [];
    }

    $is_new_lead = true;
    if (!empty($leads) && ($leads[0]['phone'] ?? '') === $phone && ($leads[0]['items_summary'] ?? '') === $summary) {
        $leads[0]['alt_phone']  = $alt_phone;
        $leads[0]['address']    = $address;
        $leads[0]['items_data'] = $items_data;
        $leads[0]['time']       = current_time('mysql');
        $is_new_lead = false;
    } else {
        array_unshift($leads, [
            'time'          => current_time('mysql'),
            'name'          => $name,
            'phone'         => $phone,
            'alt_phone'     => $alt_phone,
            'address'       => $address,
            'items_summary' => $summary,
            'items_data'    => $items_data
        ]);
    }
    update_option('wqcp_incomplete_leads', array_slice($leads, 0, 150), false);

    if ($is_new_lead && get_option('wqcp_webhook_on_lead', 0)) {
        wqcp_send_webhook_notification('incomplete_lead', [
            'name'          => $name,
            'phone'         => $phone,
            'alt_phone'     => $alt_phone,
            'address'       => $address,
            'items_summary' => $summary
        ]);
    }

    wp_send_json_success();
}

add_action('wp_ajax_wqcp_create_order', 'wqcp_create_order');
add_action('wp_ajax_nopriv_wqcp_create_order', 'wqcp_create_order');
function wqcp_create_order() {
    check_ajax_referer('wqcp_ajax_nonce', 'nonce');

    $raw_items           = isset( $_POST['items'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['items'] ) ), true ) : array();
    $name                = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
    $address             = isset( $_POST['address'] ) ? sanitize_text_field( wp_unslash( $_POST['address'] ) ) : '';
    $note                = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
    $coupon_code         = isset( $_POST['coupon'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon'] ) ) : '';
    $delivery_cost       = max(0, floatval($_POST['delivery'] ?? 0));
    $delivery_name       = isset( $_POST['delivery_name'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_name'] ) ) : 'Delivery Charge';
    $delivery_slot       = isset( $_POST['delivery_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['delivery_slot'] ) ) : '';
    $payment_method      = sanitize_key($_POST['payment_method'] ?? 'cod');
    $is_advance_delivery = isset( $_POST['is_advance_delivery'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['is_advance_delivery'] ) );
    $advance_trx_id      = isset( $_POST['advance_trx_id'] ) ? sanitize_text_field( wp_unslash( $_POST['advance_trx_id'] ) ) : '';
    $phone               = isset( $_POST['phone'] ) ? wqcp_clean_phone_bd( sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '';
    $alt_phone           = isset( $_POST['alt_phone'] ) ? wqcp_clean_phone_bd( sanitize_text_field( wp_unslash( $_POST['alt_phone'] ) ) ) : '';

    if (empty($name) || empty($phone) || empty($address)) {
        wp_send_json_error('অনুগ্রহ করে নাম, ফোন নম্বর এবং ঠিকানা পূরণ করুন।');
    }
    if (!preg_match('/^01[3-9]\d{8}$/', $phone) || strlen($phone) !== 11) {
        wp_send_json_error('ফোন নম্বর অবশ্যই ১১ ডিজিটের সঠিক বাংলাদেশি নম্বর হতে হবে।');
    }
    if (empty($raw_items) || !is_array($raw_items)) {
        wp_send_json_error('অর্ডারের জন্য কোনো প্রোডাক্ট পাওয়া যায়নি।');
    }

    $is_watchlist_phone = wqcp_is_phone_in_watchlist($phone);
    if ($is_watchlist_phone && get_option('wqcp_blocked_phone_action', 'warn') === 'block') {
        wp_send_json_error('দুঃখিত, এই নম্বর থেকে অনলাইন অর্ডার সাময়িকভাবে বন্ধ রয়েছে।');
    }

    $cooldown_mins = max(0, intval(get_option('wqcp_repeat_order_minutes', 5)));
    if ($cooldown_mins > 0) {
        $lock_key = 'wqcp_order_lock_' . md5($phone);
        if (get_transient($lock_key)) {
            wp_send_json_error('এই নম্বর থেকে কিছুক্ষণ আগেই একটি অর্ডার করা হয়েছে। অনুগ্রহ করে ' . $cooldown_mins . ' মিনিট পর আবার চেষ্টা করুন।');
        }
    }

    try {
        $order = wc_create_order();
        $added_any = false;
        $subtotal_calc = 0;
        $added_ids = [];
        $items_summary_arr = [];

        foreach ($raw_items as $it) {
            $pid = intval($it['product_id'] ?? 0);
            $pqty = max(1, intval($it['qty'] ?? 1));
            $product = wc_get_product($pid);
            if ($product) {
                $resolved = wqcp_resolve_target_product($product, []);
                if (!$resolved->is_in_stock() || ($resolved->managing_stock() && !$resolved->has_enough_stock($pqty))) {
                    wp_send_json_error($resolved->get_name() . ' প্রোডাক্টটির পর্যাপ্ত স্টক নেই।');
                }
                $order->add_product($resolved, $pqty);
                $subtotal_calc += floatval($resolved->get_price()) * $pqty;
                $added_ids[] = $resolved->get_id();
                $items_summary_arr[] = $resolved->get_name() . ' x' . $pqty;
                $added_any = true;
            }
        }
        if (!$added_any) {
            wp_send_json_error('প্রোডাক্ট যোগ করা সম্ভব হয়নি।');
        }

        $prev_orders = wqcp_get_phone_order_count_bd($phone);

        $order->set_address(['first_name' => $name, 'phone' => $phone, 'address_1' => $address, 'country' => 'BD'], 'billing');
        $order->set_address(['first_name' => $name, 'address_1' => $address, 'country' => 'BD'], 'shipping');

        $partial_type = get_option('wqcp_partial_amount_type', 'delivery');
        $partial_custom_amt = max(0, floatval(get_option('wqcp_partial_custom_amount', 100)));
        $advance_paid_amt = ($partial_type === 'fixed') ? $partial_custom_amt : $delivery_cost;

        $full_note = $note;
        if ($alt_phone !== '') {
            $order->update_meta_data('_wqcp_alt_phone', $alt_phone);
            $full_note = trim($full_note . "\n[Alt Phone: " . $alt_phone . "]");
        }
        if ($delivery_slot !== '') {
            $order->update_meta_data('_wqcp_delivery_slot', $delivery_slot);
            $full_note = trim($full_note . "\n[Preferred Time: " . $delivery_slot . "]");
        }
        if ($is_advance_delivery && $advance_paid_amt > 0) {
            $adv_info = '[Advance Paid: ' . $advance_paid_amt . ' | TrxID: ' . $advance_trx_id . ']';
            $full_note = trim($full_note . "\n" . $adv_info);
            $order->update_meta_data('_wqcp_advance_delivery_paid', $advance_paid_amt);
            $order->update_meta_data('_wqcp_advance_trx_id', $advance_trx_id);
        }
        if ($is_watchlist_phone) {
            $order->update_meta_data('_wqcp_high_risk_phone', '1');
            $full_note = trim($full_note . "\n[⚠️ Warning: Phone is in Blocked/Watchlist]");
        }
        if (!empty($full_note)) {
            $order->set_customer_note($full_note);
        }

        if ($delivery_cost > 0) {
            $shipping = new WC_Order_Item_Shipping();
            $shipping->set_method_title($delivery_name ?: 'Delivery Charge');
            $shipping->set_total($delivery_cost);
            $order->add_item($shipping);
        }

        if (!empty($coupon_code)) {
            $coupon_check = wqcp_calculate_valid_coupon_discount($coupon_code, $subtotal_calc, $added_ids, $phone);
            if ($coupon_check['valid']) {
                $order->apply_coupon(wc_format_coupon_code($coupon_code));
            }
        }

        $gateways = WC()->payment_gateways->get_available_payment_gateways();
        $valid_gateway = isset($gateways[$payment_method]) ? $payment_method : 'cod';
        $order->set_payment_method($valid_gateway);
        $order->update_meta_data('_wqcp_order_source', 'Quick Checkout Popup');
        $order->update_meta_data('_wqcp_previous_orders_count', intval($prev_orders));
        $order->calculate_totals();
        $order->update_status('processing', 'Quick Checkout Popup Order');

        if ($cooldown_mins > 0) {
            set_transient('wqcp_order_lock_' . md5($phone), 1, $cooldown_mins * MINUTE_IN_SECONDS);
        }

        $leads = get_option('wqcp_incomplete_leads', []);
        if (is_array($leads) && !empty($leads)) {
            $filtered = array_values(array_filter($leads, function($l) use ($phone) {
                return ($l['phone'] ?? '') !== $phone;
            }));
            update_option('wqcp_incomplete_leads', $filtered, false);
        }

        wqcp_send_webhook_notification('new_order', [
            'order_id'       => $order->get_id(),
            'customer_name'  => $name,
            'phone'          => $phone,
            'alt_phone'      => $alt_phone,
            'address'        => $address,
            'delivery_area'  => $delivery_name,
            'delivery_slot'  => $delivery_slot,
            'payment_method' => $valid_gateway,
            'total'          => floatval($order->get_total()),
            'items'          => implode(', ', $items_summary_arr),
            'high_risk'      => $is_watchlist_phone
        ]);

        if (WC()->cart) {
            WC()->cart->empty_cart();
        }

        wp_send_json_success([
            'order_id' => $order->get_id(),
            'total'    => $order->get_total(),
            'redirect' => $order->get_checkout_order_received_url()
        ]);
    } catch (Exception $e) {
        wp_send_json_error($e->getMessage());
    }
}
