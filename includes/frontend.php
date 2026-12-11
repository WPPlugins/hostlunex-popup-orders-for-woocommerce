<?php
/**
 * Frontend Trigger Buttons, Popup Modal & Assets Enqueue Module
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('woocommerce_after_add_to_cart_button', 'wqcp_render_single_trigger_button');
add_action('woocommerce_after_shop_loop_item', 'wqcp_render_shop_trigger_button', 15);

function wqcp_render_single_trigger_button() {
    if (!get_option('wqcp_enable_plugin', 1) || !get_option('wqcp_show_on_single_product', 1)) {
        return;
    }
    if (function_exists('is_product') && !is_product()) {
        return;
    }
    wqcp_output_3d_button_html();
}

function wqcp_render_shop_trigger_button() {
    if (!get_option('wqcp_enable_plugin', 1) || !get_option('wqcp_show_on_shop', 1)) {
        return;
    }
    if (function_exists('is_product') && is_product()) {
        return;
    }
    wqcp_output_3d_button_html();
}

function wqcp_output_3d_button_html() {
    global $product;
    if (!$product) {
        return;
    }
    $btn_text = (string) get_option( 'wqcp_btn_text', 'Order Now' );
    echo '<button type="button" class="wqcp-open-btn wqcp-3d-btn" data-product-id="' . esc_attr($product->get_id()) . '" style="margin-top:8px; width:100%; max-width:260px;">' . esc_html( $btn_text ) . '</button>';
}

add_action('wp_enqueue_scripts', 'wqcp_enqueue_assets');
function wqcp_enqueue_assets() {
    if (!class_exists('WooCommerce') || !get_option('wqcp_enable_plugin', 1) || is_admin()) {
        return;
    }

    wp_enqueue_style('wqcp-popup-style', WQCP_PLUGIN_URL . 'assets/css/popup.css', [], WQCP_VERSION);
    wp_enqueue_script('wqcp-popup-script', WQCP_PLUGIN_URL . 'assets/js/popup.js', ['jquery'], WQCP_VERSION, true);

    $color        = sanitize_hex_color(get_option('wqcp_primary_color', '#f59e0b')) ?: '#f59e0b';
    $shadow       = sanitize_hex_color(get_option('wqcp_shadow_color', '#b45309')) ?: '#b45309';
    $title_color  = sanitize_hex_color(get_option('wqcp_title_color', '#1d4ed8')) ?: '#1d4ed8';
    $currency_sym = get_woocommerce_currency_symbol();

    $custom_css = "
        .wqcp-3d-btn {
            background: {$color};
            box-shadow: 0 5px 0 {$shadow}, 0 10px 18px rgba(0,0,0,0.18);
        }
        .wqcp-3d-btn:active {
            box-shadow: 0 1px 0 {$shadow}, 0 3px 6px rgba(0,0,0,0.2);
        }
        .wqcp-title, .wqcp-prod-title {
            color: {$title_color};
        }
        .wqcp-input-group:focus-within {
            border-color: {$title_color};
            box-shadow: 0 0 0 2px rgba(29, 78, 216, 0.12);
        }
        .wqcp-coupon-row .wqcp-coupon-btn {
            background-color: {$color} !important;
        }
    ";
    wp_add_inline_style('wqcp-popup-style', $custom_css);

    $latest_prod_id = 0;
    $recent_prods = wc_get_products(['limit' => 1, 'status' => 'publish', 'return' => 'ids']);
    if (!empty($recent_prods)) {
        $latest_prod_id = intval($recent_prods[0]);
    }

    wp_localize_script('wqcp-popup-script', 'wqcpConfig', [
        'ajaxUrl'              => admin_url('admin-ajax.php'),
        'nonce'                => wp_create_nonce('wqcp_ajax_nonce'),
        'currencySym'          => wp_specialchars_decode($currency_sym, ENT_QUOTES),
        'currencyCode'         => get_woocommerce_currency(),
        'latestProdId'         => $latest_prod_id,
        'defaultOrderText'     => wp_specialchars_decode(get_option('wqcp_place_order_text', 'Place Order'), ENT_QUOTES),
        'overrideDefault'      => (bool) get_option('wqcp_override_default_btn', 1),
        'requireVariation'     => (bool) get_option('wqcp_require_variation', 0),
        'enableInpopupVar'     => (bool) get_option('wqcp_enable_inpopup_variation', 1),
        'enableStockBadge'     => (bool) get_option('wqcp_enable_stock_badge', 1),
        'stockThreshold'       => max(1, intval(get_option('wqcp_low_stock_threshold', 10))),
        'enableLeadCapture'    => (bool) get_option('wqcp_enable_lead_capture', 1),
        'partialAmountType'    => get_option('wqcp_partial_amount_type', 'delivery'),
        'partialCustomAmount'  => max(0, floatval(get_option('wqcp_partial_custom_amount', 100))),
    ]);
}

add_action('wp_footer', 'wqcp_render_popup_modal', 999);
function wqcp_render_popup_modal() {
    if (!class_exists('WooCommerce') || !get_option('wqcp_enable_plugin', 1) || is_admin()) {
        return;
    }

    $title = (string) get_option( 'wqcp_popup_title', 'Complete the Form to Order' );
    $order_text = (string) get_option( 'wqcp_place_order_text', 'Place Order' );
    $trust_badge_text  = trim((string) get_option('wqcp_trust_badge_text', '১০০% নিরাপদ অর্ডার • পণ্য হাতে পেয়ে মূল্য পরিশোধের সুবিধা'));
    $delivery_est_text = trim((string) get_option('wqcp_delivery_estimate_text', 'ঢাকার ভেতরে ১–২ দিন, ঢাকার বাইরে ২–৪ দিনের মধ্যে ডেলিভারি'));
    $currency_sym      = get_woocommerce_currency_symbol();
    $enable_alt_phone  = get_option('wqcp_enable_alt_phone', 0);
    $enable_slot       = get_option('wqcp_enable_delivery_slot', 0);
    $enable_note       = get_option('wqcp_enable_note', 1);
    $enable_coupon     = get_option('wqcp_enable_coupon', 1);
    $enable_related    = get_option('wqcp_enable_related', 0);
    $enable_partial    = get_option('wqcp_enable_partial_payment', 0);
    $partial_number = (string) get_option( 'wqcp_partial_payment_number', 'Mobile Wallet: 017XXXXXXXX' );

    $raw_slots = (string) get_option('wqcp_delivery_slots', "Any Time (যেকোনো সময়)\nMorning (সকাল ১০টা - দুপুর ২টা)\nAfternoon (দুপুর ২টা - বিকাল ৬টা)\nEvening (বিকাল ৬টা - রাত ৯টা)");
    $slots = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $raw_slots)));

    $delivery_mode = get_option('wqcp_delivery_mode', 'auto');
    $zones = [];
    if ($delivery_mode === 'auto') {
        $zones = wqcp_get_auto_shipping_zones();
    }
    if (empty($zones)) {
        $raw_zones = get_option('wqcp_delivery_zones', "Inside Dhaka | 70\nOutside Dhaka | 130");
        $lines = explode("\n", trim($raw_zones));
        foreach ($lines as $line) {
            if (strpos($line, '|') !== false) {
                list($z_name, $z_cost) = array_map('trim', explode('|', $line, 2));
                $zones[] = ['name' => $z_name, 'cost' => floatval($z_cost)];
            }
        }
    }
    if (empty($zones)) {
        $zones[] = ['name' => 'Standard Delivery', 'cost' => 0];
    }
    $first_delivery = $zones[0]['cost'];
    $gateways = WC()->payment_gateways->get_available_payment_gateways();
    ?>
    <div class="wqcp-overlay" id="wqcpOverlay">
        <div class="wqcp-modal">
            <button type="button" class="wqcp-close" id="wqcpClose" aria-label="Close">&times;</button>
            <div class="wqcp-header">
                <div class="wqcp-title"><?php echo esc_html( $title ); ?></div>
                <p class="wqcp-subtitle">সঠিক তথ্য দিয়ে নিচের বাটনে ক্লিক করে অর্ডার কনফার্ম করুন</p>
            </div>

            <form id="wqcpOrderForm">
                <input type="hidden" id="wqcpDiscount" value="0">
                <input type="hidden" id="wqcpDelivery" value="<?php echo esc_attr($first_delivery); ?>">

                <div class="wqcp-items-list" id="wqcpItemsList">
                    <div style="text-align:center; padding:10px; font-size:12.5px;">Loading items...</div>
                </div>

                <div id="wqcpUpsellFreeShippingSlot"></div>

                <div class="wqcp-row-2col">
                    <div>
                        <label class="wqcp-mini-label">🚚 Delivery Area</label>
                        <select class="wqcp-mini-select" id="wqcpDeliverySelect">
                            <?php foreach ($zones as $z) : ?>
                                <option value="<?php echo esc_attr($z['cost']); ?>" data-zone-name="<?php echo esc_attr($z['name']); ?>">
                                    <?php echo esc_html( $z['name'] ); ?> (<?php echo esc_html( number_format_i18n( floatval( $z['cost'] ), 2 ) . wp_specialchars_decode( $currency_sym, ENT_QUOTES ) ); ?>))
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="wqcp-mini-label">💳 Payment Method</label>
                        <select class="wqcp-mini-select" id="wqcpPaymentMethod">
                            <?php if (!empty($gateways)) : foreach ($gateways as $id => $gateway) : ?>
                                <option value="<?php echo esc_attr($id); ?>"><?php echo esc_html($gateway->get_title()); ?></option>
                            <?php endforeach; else : ?>
                                <option value="cod">Cash on delivery</option>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>

                <?php if ($delivery_est_text !== '') : ?>
                    <div style="background:#f0fdf4; border:1px solid #bbf7d0; color:#166534; font-size:11.5px; padding:5px 9px; border-radius:6px; margin-bottom:8px; text-align:center;">
                        ⏱️ <?php echo esc_html($delivery_est_text); ?>
                    </div>
                <?php endif; ?>

                <?php if ($enable_partial) : ?>
                    <div class="wqcp-partial-box">
                        <label>
                            <input type="checkbox" id="wqcpAdvanceDeliveryToggle" value="1">
                            <span>অগ্রিম পেমেন্ট করুন (বাকি টাকা ক্যাশ অন ডেলিভারি)</span>
                        </label>
                        <div class="wqcp-partial-trx" id="wqcpPartialTrxWrap">
                            <div>অগ্রিম পেমেন্ট পাঠান: <strong><?php echo esc_html( (string) $partial_number ); ?></strong></div>
                            <input type="text" id="wqcpAdvanceTrxId" placeholder="পেমেন্ট Transaction ID (TrxID) লিখুন">
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($enable_coupon) : ?>
                    <div class="wqcp-coupon-row">
                        <div class="wqcp-input-icon">🎁</div>
                        <input type="text" id="wqcpCouponCode" placeholder="Coupon code (optional)">
                        <button type="button" class="wqcp-coupon-btn" id="wqcpApplyCoupon">Apply</button>
                    </div>
                    <div class="wqcp-msg" id="wqcpCouponMsg"></div>
                <?php endif; ?>

                <div class="wqcp-summary">
                    <div class="wqcp-summary-row">
                        <span>Product Price:</span>
                        <strong><span id="wqcpSubTotal">0.00</span><?php echo esc_html( wp_specialchars_decode( $currency_sym, ENT_QUOTES ) ); ?></strong>
                    </div>
                    <div class="wqcp-summary-row">
                        <span>Delivery Cost:</span>
                        <strong><span id="wqcpDeliveryText"><?php echo number_format($first_delivery, 2); ?></span><?php echo esc_html( wp_specialchars_decode( $currency_sym, ENT_QUOTES ) ); ?></strong>
                    </div>
                    <div class="wqcp-summary-row" id="wqcpAdvanceRow" style="display:none; color:#b45309;">
                        <span>Advance Paid:</span>
                        <strong>-<span id="wqcpAdvancePaidText">0.00</span><?php echo esc_html( wp_specialchars_decode( $currency_sym, ENT_QUOTES ) ); ?></strong>
                    </div>
                    <div class="wqcp-summary-total">
                        <span id="wqcpGrandLabel">Total Cost:</span>
                        <span><span id="wqcpGrandTotal">0.00</span><?php echo esc_html( wp_specialchars_decode( $currency_sym, ENT_QUOTES ) ); ?></span>
                    </div>
                </div>

                <?php if ($enable_related) : ?>
                    <div id="wqcpRelatedWrap" style="display:none;">
                        <div style="font-size:12px; font-weight:700; margin-bottom:4px;">You May Also Like</div>
                        <div id="wqcpRelatedBox"></div>
                    </div>
                <?php endif; ?>

                <div class="wqcp-section-heading">📦 Delivery &amp; Customer Information</div>
                <div class="wqcp-customer-card">
                    <div class="wqcp-input-group">
                        <div class="wqcp-input-icon">👤</div>
                        <input type="text" id="wqcpName" placeholder="আপনার নাম লিখুন (Customer Name)" autocomplete="name" required>
                    </div>

                    <div class="wqcp-input-group">
                        <div class="wqcp-input-icon">📞</div>
                        <input type="tel" id="wqcpPhone" placeholder="মোবাইল নম্বর (01XXXXXXXXX)" maxlength="11" inputmode="numeric" autocomplete="tel" required>
                    </div>
                    <div class="wqcp-msg" id="wqcpPhoneMsg" style="color:#dc2626;"></div>

                    <?php if ($enable_alt_phone) : ?>
                        <div class="wqcp-input-group">
                            <div class="wqcp-input-icon">📱</div>
                            <input type="tel" id="wqcpAltPhone" placeholder="বিকল্প মোবাইল নম্বর (Optional)" maxlength="11" inputmode="numeric">
                        </div>
                    <?php endif; ?>

                    <div class="wqcp-input-group">
                        <div class="wqcp-input-icon">📍</div>
                        <input type="text" id="wqcpAddress" placeholder="সম্পূর্ণ ঠিকানা (বাসা/রোড, থানা, জেলা)" autocomplete="street-address" required>
                    </div>

                    <?php if ($enable_slot && !empty($slots)) : ?>
                        <div style="margin-bottom:7px;">
                            <select class="wqcp-mini-select" id="wqcpDeliverySlot">
                                <?php foreach ($slots as $slot_label) : ?>
                                    <option value="<?php echo esc_attr($slot_label); ?>">🕒 <?php echo esc_html($slot_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($enable_note) : ?>
                        <textarea class="wqcp-textarea" id="wqcpNote" placeholder="অতিরিক্ত কোনো নির্দেশনা থাকলে লিখুন (Optional)"></textarea>
                    <?php endif; ?>
                </div>

                <button type="submit" class="wqcp-3d-btn wqcp-submit-trigger" id="wqcpSubmitBtn" style="width:100%;">
                    🛍️ <span id="wqcpSubmitLabel"><?php echo esc_html( $order_text ); ?></span> <span id="wqcpBtnTotalWrap" style="opacity:0.95;"></span>
                </button>

                <?php if ($trust_badge_text !== '') : ?>
                    <div class="wqcp-trust-note">
                        <span>🔒</span> <span><?php echo esc_html($trust_badge_text); ?></span>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
    <?php
}
