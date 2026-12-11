jQuery(document).ready(function($) {
    if (typeof wqcpConfig === 'undefined') return;

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function(m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
        });
    }

    let popupItems = [];
    let leadSavedForPhone = '';
    const ajaxUrl = wqcpConfig.ajaxUrl;
    let wqcpNonce = wqcpConfig.nonce;
    const partialAmountType = wqcpConfig.partialAmountType || 'delivery';
    const partialCustomAmount = parseFloat(wqcpConfig.partialCustomAmount) || 0;

    function refreshWqcpNonce(callback) {
        $.post(ajaxUrl, { action: 'wqcp_refresh_nonce' }, function(res) {
            if (res && res.success && res.data && res.data.nonce) {
                wqcpNonce = res.data.nonce;
            }
            if (typeof callback === 'function') callback();
        }).fail(function() {
            if (typeof callback === 'function') callback();
        });
    }
    const currencySym = wqcpConfig.currencySym || '৳';
    const currencyCode = wqcpConfig.currencyCode || 'BDT';
    const latestProdId = parseInt(wqcpConfig.latestProdId, 10) || 0;
    const defaultOrderText = wqcpConfig.defaultOrderText || 'Place Order';
    const requireVariation = Boolean(wqcpConfig.requireVariation);
    const enableInpopupVariation = Boolean(wqcpConfig.enableInpopupVar);
    const enableStockBadge = Boolean(wqcpConfig.enableStockBadge);
    const stockThreshold = parseInt(wqcpConfig.stockThreshold, 10) || 10;
    const enableLeadCapture = Boolean(wqcpConfig.enableLeadCapture);
    const overrideDefault = Boolean(wqcpConfig.overrideDefault);

    try {
        const savedProfile = JSON.parse(localStorage.getItem('wqcp_customer_profile') || '{}');
        if (savedProfile.name) $('#wqcpName').val(savedProfile.name);
        if (savedProfile.phone) $('#wqcpPhone').val(savedProfile.phone);
        if (savedProfile.address) $('#wqcpAddress').val(savedProfile.address);
    } catch (err) {}

    function persistCustomerProfile() {
        try {
            localStorage.setItem('wqcp_customer_profile', JSON.stringify({
                name: ($('#wqcpName').val() || '').trim(),
                phone: ($('#wqcpPhone').val() || '').trim(),
                address: ($('#wqcpAddress').val() || '').trim()
            }));
        } catch (err) {}
    }

    function getRawItemsSubtotal() {
        return popupItems.reduce(function(sum, item) {
            return sum + (parseFloat(item.price) * parseInt(item.qty, 10));
        }, 0);
    }

    function getGrandTotalValue() {
        const rawSub = getRawItemsSubtotal();
        const discount = parseFloat($('#wqcpDiscount').val()) || 0;
        const delivery = popupItems.length > 0 ? (parseFloat($('#wqcpDelivery').val()) || 0) : 0;
        let sub = rawSub - discount;
        if (sub < 0) sub = 0;
        const fullGrand = sub + delivery;
        const rawAdvance = (partialAmountType === 'fixed') ? partialCustomAmount : delivery;
        const advanceAmount = Math.min(fullGrand, Math.max(0, rawAdvance));
        const isAdvance = $('#wqcpAdvanceDeliveryToggle').is(':checked') && advanceAmount > 0;
        const dueAmount = isAdvance ? Math.max(0, fullGrand - advanceAmount) : fullGrand;
        return {
            rawSub: rawSub,
            sub: sub,
            delivery: delivery,
            grand: fullGrand,
            isAdvance: isAdvance,
            advanceAmount: advanceAmount,
            dueAmount: dueAmount
        };
    }

    function syncUpsellAndShippingWidget() {
        const totals = getGrandTotalValue();
        const prodIds = popupItems.map(function(it) { return parseInt(it.id, 10) || 0; }).filter(Boolean);
        $(document).trigger('wqcp:popup_updated', [{ subtotal: totals.sub, productIds: prodIds }]);
        if (popupItems.length > 0) {
            $(document).trigger('wqcp:product_context', [{
                name: popupItems[0].name,
                price: parseFloat(popupItems[0].price).toFixed(0) + currencySym,
                url: window.location.href
            }]);
        }
    }

    function renderPopupItems() {
        let html = '';
        popupItems.forEach(function(item, idx) {
            let stockHtml = '';
            if (enableStockBadge && item.stock_qty !== null && item.stock_qty !== undefined && item.stock_qty > 0 && item.stock_qty <= stockThreshold) {
                stockHtml = `<div><span class="wqcp-stock-badge">🔥 মাত্র ${parseInt(item.stock_qty, 10)}টি স্টকে বাকি আছে</span></div>`;
            }

            let varSelectHtml = '';
            if (enableInpopupVariation && Array.isArray(item.variations) && item.variations.length > 1) {
                const optionsHtml = item.variations.map(function(v) {
                    const selectedAttr = (parseInt(v.id, 10) === parseInt(item.id, 10)) ? 'selected' : '';
                    return `<option value="${parseInt(v.id, 10)}" ${selectedAttr}>${escapeHtml(v.label)} — ${parseFloat(v.price).toFixed(0)}${escapeHtml(currencySym)}</option>`;
                }).join('');
                varSelectHtml = `<select class="wqcp-var-select" data-idx="${idx}">${optionsHtml}</select>`;
            }

            html += `
            <div class="wqcp-product-card" data-index="${idx}">
                <button type="button" class="wqcp-remove-item-btn" data-idx="${idx}" title="Remove product" aria-label="Remove product">&times;</button>
                <img src="${escapeHtml(item.image)}" alt="">
                <div style="flex:1;">
                    <div class="wqcp-prod-title">${escapeHtml(item.name)}</div>
                    <div>
                        <span class="wqcp-prod-price">${parseFloat(item.price).toFixed(2)}${escapeHtml(currencySym)}</span>
                        <span class="wqcp-prod-meta">${escapeHtml(item.meta || '')}</span>
                    </div>
                    ${stockHtml}
                    ${varSelectHtml}
                    <div class="wqcp-qty-box">
                        <button type="button" class="wqcp-qty-minus" data-idx="${idx}">-</button>
                        <span class="wqcp-qty-val">${parseInt(item.qty, 10)}</span>
                        <button type="button" class="wqcp-qty-plus" data-idx="${idx}">+</button>
                    </div>
                </div>
            </div>`;
        });
        $('#wqcpItemsList').html(html || '<div style="text-align:center; padding:10px; font-size:12.5px; color:#dc2626;">কোনো প্রোডাক্ট সিলেক্ট করা নেই। নিচে থেকে Add করুন বা পপআপ বন্ধ করুন।</div>');
    }

    function updateTotals() {
        const totals = getGrandTotalValue();
        $('#wqcpSubTotal').text(totals.sub.toFixed(2));
        $('#wqcpDeliveryText').text(totals.delivery.toFixed(2));

        if (totals.isAdvance) {
            $('#wqcpAdvanceRow').show();
            $('#wqcpAdvancePaidText').text(totals.advanceAmount.toFixed(2));
            $('#wqcpGrandLabel').text('Cash on Delivery Due:');
            $('#wqcpGrandTotal').text(totals.dueAmount.toFixed(2));
        } else {
            $('#wqcpAdvanceRow').hide();
            $('#wqcpGrandLabel').text('Total Cost:');
            $('#wqcpGrandTotal').text(totals.grand.toFixed(2));
        }

        if (popupItems.length > 0 && totals.dueAmount > 0) {
            const formattedDue = Number.isInteger(totals.dueAmount) ? totals.dueAmount.toFixed(0) : totals.dueAmount.toFixed(2);
            $('#wqcpBtnTotalWrap').text('(' + formattedDue + currencySym + ')');
        } else {
            $('#wqcpBtnTotalWrap').text('');
        }
        syncUpsellAndShippingWidget();
    }

    $('#wqcpAdvanceDeliveryToggle').on('change', function() {
        if ($(this).is(':checked')) {
            $('#wqcpPartialTrxWrap').slideDown(150);
        } else {
            $('#wqcpPartialTrxWrap').slideUp(150);
        }
        updateTotals();
    });

    $(document).on('change', '.wqcp-var-select', function() {
        const idx = parseInt($(this).data('idx'), 10);
        const newVarId = parseInt($(this).val(), 10);
        const item = popupItems[idx];
        if (!item || !Array.isArray(item.variations)) return;

        const chosen = item.variations.find(function(v) { return parseInt(v.id, 10) === newVarId; });
        if (chosen) {
            item.id        = chosen.id;
            item.name      = chosen.name || item.name;
            item.price     = parseFloat(chosen.price) || 0;
            item.image     = chosen.image || item.image;
            item.meta      = chosen.label || '';
            item.stock_qty = chosen.stock_qty;
            renderPopupItems();
            updateTotals();
        }
    });

    $(document).on('click', '.wqcp-remove-item-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const idx = parseInt($(this).data('idx'), 10);
        if (!isNaN(idx) && popupItems[idx]) {
            popupItems.splice(idx, 1);
            if (popupItems.length === 0) {
                $('#wqcpDiscount').val(0);
                $('#wqcpCouponMsg').hide().text('');
            }
            renderPopupItems();
            updateTotals();
        }
    });

    $(document).on('click', '.scus-popup-add-btn', function(e) {
        e.preventDefault();
        const btn = $(this);
        const prodId = parseInt(btn.data('product-id'), 10);
        if (!prodId) return;

        btn.prop('disabled', true).text('Adding...');
        $.post(ajaxUrl, {
            action: 'scus_ajax_add_to_cart',
            product_id: prodId,
            nonce: wqcpNonce
        }, function(res) {
            if (res.success) {
                const existingIdx = popupItems.findIndex(function(it) { return parseInt(it.id, 10) === prodId; });
                if (existingIdx !== -1) {
                    popupItems[existingIdx].qty = parseInt(popupItems[existingIdx].qty, 10) + 1;
                } else {
                    popupItems.push({
                        id: prodId,
                        name: btn.data('name') || 'Add-on Product',
                        price: parseFloat(btn.data('price')) || 0,
                        qty: 1,
                        image: btn.data('image') || '',
                        meta: '',
                        stock_qty: null,
                        variations: []
                    });
                }
                renderPopupItems();
                updateTotals();
                $(document.body).trigger('wc_fragment_refresh');
            } else {
                btn.prop('disabled', false).text('+ Add');
            }
        });
    });

    function normalizeAndValidatePhone(rawVal) {
        let digits = (rawVal || '').replace(/\D/g, '');
        if (digits.startsWith('880') && digits.length === 13) digits = '0' + digits.slice(3);
        if (digits.length > 11) digits = digits.slice(0, 11);
        return { digits: digits, isValid: /^01[3-9]\d{8}$/.test(digits) && digits.length === 11 };
    }

    function maybeCaptureIncompleteLead() {
        if (!enableLeadCapture || !popupItems.length) return;
        const cName = ($('#wqcpName').val() || '').trim();
        const phoneCheck = normalizeAndValidatePhone($('#wqcpPhone').val());
        const cAddr = ($('#wqcpAddress').val() || '').trim();
        if (!cName || !phoneCheck.isValid) return;

        const dedupeKey = phoneCheck.digits + '|' + cAddr;
        if (leadSavedForPhone === dedupeKey) return;
        leadSavedForPhone = dedupeKey;

        const summary = popupItems.map(function(it) {
            return it.name + (it.meta ? ' (' + it.meta + ')' : '') + ' x' + it.qty;
        }).join(', ');

        const itemsPayload = popupItems.map(function(it) {
            return { id: it.id, qty: it.qty };
        });

        $.post(ajaxUrl, {
            action: 'wqcp_save_incomplete_lead',
            nonce: wqcpNonce,
            name: cName,
            phone: phoneCheck.digits,
            alt_phone: ($('#wqcpAltPhone').length ? ($('#wqcpAltPhone').val() || '').replace(/\D/g, '') : ''),
            address: cAddr,
            items_summary: summary,
            items_data: JSON.stringify(itemsPayload)
        });
    }

    $('#wqcpName, #wqcpAddress').on('blur', function() {
        persistCustomerProfile();
        maybeCaptureIncompleteLead();
    });

    $('#wqcpPhone').on('input', function() {
        let raw = $(this).val().replace(/\D/g, '');
        if (raw.startsWith('880') && raw.length > 11) raw = '0' + raw.slice(3);
        if (raw.length > 11) raw = raw.slice(0, 11);
        $(this).val(raw);
        const check = normalizeAndValidatePhone(raw);
        if (raw.length > 0 && !check.isValid) {
            $('#wqcpPhoneMsg').show().text('সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (যেমন: 017XXXXXXXX)।');
        } else {
            $('#wqcpPhoneMsg').hide().text('');
            if (check.isValid) {
                persistCustomerProfile();
                maybeCaptureIncompleteLead();
            }
        }
    });

    function firePurchaseTracking(orderId, totalAmount, totalQty) {
        const firstItem = popupItems[0] || { id: '', name: 'Order' };
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({
            event: 'purchase',
            ecommerce: {
                transaction_id: String(orderId),
                value: parseFloat(totalAmount),
                currency: currencyCode,
                items: popupItems.map(function(it) {
                    return { item_id: String(it.id), item_name: String(it.name), quantity: parseInt(it.qty, 10), price: parseFloat(it.price) || 0 };
                })
            }
        });
        if (typeof fbq === 'function') {
            fbq('track', 'Purchase', {
                value: parseFloat(totalAmount),
                currency: currencyCode,
                content_ids: popupItems.map(function(it){ return String(it.id); }),
                content_name: firstItem.name,
                content_type: 'product',
                num_items: parseInt(totalQty, 10),
                order_id: String(orderId)
            });
        }
    }

    window.openQuickCheckoutWithCart = function() {
        $('#wqcpDiscount').val(0);
        $('#wqcpCouponMsg').hide();
        $('#wqcpPhoneMsg').hide().text('');
        $('#wqcpItemsList').html('<div style="text-align:center; padding:10px; font-size:12.5px;">Loading cart items...</div>');
        $('#wqcpOverlay').attr('style', 'display:flex !important; z-index:999999 !important;'); refreshWqcpNonce();

        $.post(ajaxUrl, { action: 'wqcp_get_cart_items', nonce: wqcpNonce }, function(res) {
            if (res.success && res.data.items && res.data.items.length > 0) {
                popupItems = res.data.items;
                renderPopupItems();
                updateTotals();
            } else {
                popupItems = [];
                renderPopupItems();
                updateTotals();
            }
        });
    };

    window.openQuickCheckoutModal = function(prodId, prodSlug, initialQty, selectedAttrs) {
        const parsedId = parseInt(prodId, 10) || 0;
        const cleanSlug = String(prodSlug || '').trim();
        if (!parsedId && !cleanSlug) {
            return;
        }
        const targetId = parsedId;
        const safeQty = Math.max(1, parseInt(initialQty, 10) || 1);

        $('#wqcpDiscount').val(0);
        $('#wqcpCouponMsg').hide();
        $('#wqcpPhoneMsg').hide().text('');
        $('#wqcpItemsList').html('<div style="text-align:center; padding:10px; font-size:12.5px;">Loading product...</div>');
        $('#wqcpOverlay').attr('style', 'display:flex !important; z-index:999999 !important;'); refreshWqcpNonce();

        $.post(ajaxUrl, {
            action: 'wqcp_get_product_data',
            product_id: targetId || 0,
            product_slug: prodSlug || '',
            selected_attrs: JSON.stringify(selectedAttrs || {}),
            nonce: wqcpNonce
        }, function(res) {
            if (res.success) {
                const d = res.data;
                popupItems = [{
                    id: d.id,
                    name: d.name,
                    price: parseFloat(d.price) || 0,
                    qty: safeQty,
                    image: d.image,
                    meta: d.meta || '',
                    stock_qty: d.stock_qty,
                    variations: d.variations || []
                }];
                renderPopupItems();
                if (d.related && $('#wqcpRelatedWrap').length) {
                    $('#wqcpRelatedBox').html(d.related);
                    $('#wqcpRelatedWrap').show();
                }
                updateTotals();
            } else {
                $('#wqcpItemsList').html('<div style="text-align:center; padding:12px; font-size:12.5px; color:#dc2626;">' + escapeHtml(res.data || 'প্রোডাক্টের তথ্য লোড করা যায়নি।') + '</div>');
            }
        }).fail(function() {
            $('#wqcpItemsList').html('<div style="text-align:center; padding:12px; font-size:12.5px; color:#dc2626;">সার্ভার থেকে প্রোডাক্ট তথ্য আনতে সমস্যা হয়েছে।</div>');
        });
    };

    function extractProductIdentifier(target) {
        let prodId = '';
        let prodSlug = '';
        let qty = 1;
        let selectedAttrs = {};
        let hasUnselectedVariation = false;

        const cardSelectors = [
            '.product', '.type-product', 'li.product', '.wc-block-grid__product',
            '.wc-block-components-product', '.e-loop-item', 'form.cart',
            '.product-item', '.product-card', '.jet-woo-builder-product',
            '.jet-woo-products__item', '.bdt-product-grid-item',
            '.premium-woo-product-wrapper', '.swiper-slide', 'article', '.card'
        ].join(', ');

        const readProductId = function(el) {
            if (!el || !(el instanceof Element)) return '';
            for (const attr of ['data-product_id', 'data-product-id', 'data-productid', 'data-id']) {
                const value = el.getAttribute(attr);
                if (value && /^\d+$/.test(String(value).trim()) && String(value).trim() !== '0') {
                    return String(value).trim();
                }
            }
            return '';
        };

        // Walk up ancestors from target to find the closest SINGLE-product container
        let productContainer = null;
        let cur = target;
        while (cur && cur !== document.body && cur !== document.documentElement) {
            if (cur.matches && cur.matches(cardSelectors)) {
                // Ensure this candidate doesn't wrap multiple product cards inside it
                const innerCards = cur.querySelectorAll('.product, .type-product, li.product, .wc-block-grid__product, .e-loop-item, .product-item, .product-card');
                const multiInner = Array.from(innerCards).filter(function(c) { return c !== cur && !c.contains(target); });
                if (multiInner.length === 0) {
                    productContainer = cur;
                    break;
                }
            }
            cur = cur.parentElement;
        }

        let productForm = target.closest('form.cart') || (productContainer ? productContainer.querySelector('form.cart') : null);
        if (!productForm && document.body.classList.contains('single-product')) {
            productForm = document.querySelector('form.cart, form.variations_form');
        }

        if (productForm) {
            const qtyInput = productForm.querySelector('input[name="quantity"], input.qty');
            if (qtyInput && qtyInput.value) {
                const parsedQty = parseInt(qtyInput.value, 10);
                if (!isNaN(parsedQty) && parsedQty > 0) qty = parsedQty;
            }

            const attrFields = productForm.querySelectorAll('select[name^="attribute_"], input[name^="attribute_"]:checked');
            attrFields.forEach(function(field) {
                if (field.name) {
                    selectedAttrs[field.name] = field.value || '';
                    if (!field.value) hasUnselectedVariation = true;
                }
            });

            const variationInput = productForm.querySelector('input[name="variation_id"]');
            const productInput = productForm.querySelector('input[name="product_id"], input[name="add-to-cart"], button[name="add-to-cart"]');

            if (variationInput && variationInput.value && variationInput.value !== '0') {
                prodId = String(variationInput.value).trim();
            } else {
                if (productForm.classList.contains('variations_form')) {
                    hasUnselectedVariation = true;
                }
                if (productInput && productInput.value && /^\d+$/.test(String(productInput.value).trim())) {
                    prodId = String(productInput.value).trim();
                }
            }
        } else if (productContainer) {
            const containerQty = productContainer.querySelector('input[name="quantity"], input.qty');
            if (containerQty && containerQty.value) {
                const parsedQty = parseInt(containerQty.value, 10);
                if (!isNaN(parsedQty) && parsedQty > 0) qty = parsedQty;
            }
        }

        // 1. Direct attributes on clicked button/link
        if (!prodId) prodId = readProductId(target);

        // 2. Query params on clicked link href (e.g. ?add-to-cart=123 or ?product_id=123)
        if (!prodId && target.matches && target.matches('a[href]')) {
            try {
                const buttonUrl = new URL(target.href, window.location.origin);
                const queryProductId = buttonUrl.searchParams.get('add-to-cart') || buttonUrl.searchParams.get('product_id') || buttonUrl.searchParams.get('p');
                if (queryProductId && /^\d+$/.test(queryProductId) && queryProductId !== '0') prodId = queryProductId;
            } catch (err) {}
        }

        // 3. Attributes on the single productContainer itself
        if (!prodId && productContainer) {
            prodId = readProductId(productContainer);
        }

        // 4. Child elements inside productContainer with data-product_id / add_to_cart_button etc.
        if (!prodId && productContainer) {
            const idEls = productContainer.querySelectorAll('[data-product_id], [data-product-id], [data-productid]');
            for (const el of idEls) {
                const val = readProductId(el);
                if (val) {
                    prodId = val;
                    break;
                }
            }
        }

        // 5. Extract product slug from link inside productContainer or target
        let linkEl = (target.matches && target.matches('a[href]')) ? target : null;
        if (!linkEl && productContainer) {
            linkEl = productContainer.querySelector(
                'a[href*="/product/"], a.woocommerce-LoopProduct-link, a.woocommerce-loop-product__link, ' +
                'h2 a[href], h3 a[href], h4 a[href], .product-title a[href], a.product-title[href], a[href]'
            );
        }
        if (linkEl && linkEl.href) {
            try {
                const urlObj = new URL(linkEl.href, window.location.origin);
                if (urlObj.origin === window.location.origin) {
                    const qPid = urlObj.searchParams.get('add-to-cart') || urlObj.searchParams.get('product_id');
                    if (!prodId && qPid && /^\d+$/.test(qPid) && qPid !== '0') {
                        prodId = qPid;
                    }
                    const parts = urlObj.pathname.split('/').filter(Boolean);
                    const productIndex = parts.findIndex(function(part) { return part.toLowerCase() === 'product'; });
                    if (productIndex !== -1 && parts[productIndex + 1]) {
                        prodSlug = decodeURIComponent(parts[productIndex + 1]);
                    } else if (parts.length > 0 && !/^(shop|cart|checkout|my-account|category|product-category|tag|product-tag|wp-admin|wp-content)$/i.test(parts[0])) {
                        prodSlug = decodeURIComponent(parts[parts.length - 1]);
                    }
                }
            } catch (err) {}
        }

        // 6. Post ID class on productContainer like "post-123"
        if (!prodId && productContainer && productContainer.className) {
            const classMatches = String(productContainer.className).match(/\bpost-(\d+)\b/);
            if (classMatches && classMatches[1]) {
                prodId = classMatches[1];
            }
        }

        if (!prodId && document.body.classList.contains('single-product')) {
            const singleForm = document.querySelector('form.cart');
            if (singleForm) {
                const idInput = singleForm.querySelector('input[name="product_id"], input[name="add-to-cart"]');
                if (idInput && idInput.value && /^\d+$/.test(String(idInput.value).trim())) {
                    prodId = String(idInput.value).trim();
                }
            }
        }

        return {
            prodId: prodId,
            prodSlug: prodSlug,
            qty: qty,
            selectedAttrs: selectedAttrs,
            hasUnselectedVariation: hasUnselectedVariation,
            productForm: productForm
        };
    }

    $('#wqcpDeliverySelect').on('change', function() {
        $('#wqcpDelivery').val(parseFloat($(this).val()) || 0);
        updateTotals();
    });

    $(document).on('click', '.wqcp-open-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const info = extractProductIdentifier(this);
        const fallbackId = $(this).attr('data-product-id') || $(this).data('product-id') || '';
        if (requireVariation && info.hasUnselectedVariation && info.productForm) {
            alert('অনুগ্রহ করে আগে পণ্যের কালার বা সাইজ সিলেক্ট করুন।');
            info.productForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        openQuickCheckoutModal(info.prodId || fallbackId, info.prodSlug, info.qty, info.selectedAttrs);
    });

    if (overrideDefault) {
        window.addEventListener('click', function(e) {
            const rawTarget = e.target;
            if (!rawTarget || !(rawTarget instanceof Element) || rawTarget.closest('#wqcpOverlay')) return;
            const target = rawTarget.closest('a, button, input[type="submit"], input[type="button"], [role="button"], .btn, .button, [data-button-type]');
            if (!target || target.disabled || target.getAttribute('aria-disabled') === 'true' || target.classList.contains('wqcp-open-btn')) return;

            const btnText = (target.innerText || target.textContent || target.value || target.getAttribute('aria-label') || target.getAttribute('title') || '').replace(/\s+/g, ' ').trim().toLowerCase();
            const href = (target.getAttribute('href') || '').toLowerCase();
            const classes = (typeof target.className === 'string' ? target.className : '').toLowerCase();
            const dataAction = (target.getAttribute('data-button-type') || target.getAttribute('data-action') || '').toLowerCase();

            const isExplicitBuyNow = btnText.includes('buy now') || btnText.includes('order now') || classes.includes('click-shop-buy-now') || classes.includes('buy-now') || classes.includes('buy_now') || classes.includes('order-now') || classes.includes('order_now') || href.includes('buy_now=1') || href.includes('buy-now=1') || dataAction === 'buy-now' || dataAction === 'order-now';
            const isAddToCart = !isExplicitBuyNow && (btnText.includes('add to cart') || btnText.includes('add to basket') || btnText.includes('কার্টে রাখুন') || btnText.includes('কার্টে যোগ') || classes.includes('add_to_cart_button') || classes.includes('single_add_to_cart_button') || classes.includes('ajax_add_to_cart') || classes.includes('add-to-cart') || target.getAttribute('name') === 'add-to-cart' || href.includes('add-to-cart='));
            if (isAddToCart) return;

            const isProceedToCheckout = !isExplicitBuyNow && (btnText.includes('proceed to checkout') || btnText.includes('checkout') || btnText.includes('চেকআউট') || classes.includes('checkout-button') || classes.includes('wc-block-cart__submit') || dataAction === 'checkout' || (href.includes('checkout') && !href.includes('/product/')));
            if (isProceedToCheckout) {
                e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation();
                window.openQuickCheckoutWithCart();
                return;
            }

            const isOrderOrBuyNow = btnText.includes('order now') || btnText.includes('buy now') || btnText.includes('order this') || btnText.includes('অর্ডার') || btnText.includes('এখনই কিনুন') || btnText.includes('কিনুন') || classes.includes('buy-now') || classes.includes('buy_now') || classes.includes('order-now') || classes.includes('order_now') || dataAction === 'buy-now' || dataAction === 'order-now';
            if (!isOrderOrBuyNow) return;
            if (target.closest('form.cart') && (target.name === 'add-to-cart' || target.classList.contains('single_add_to_cart_button'))) return;

            e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation();
            const info = extractProductIdentifier(target);
            if (requireVariation && info.hasUnselectedVariation && info.productForm) {
                alert('অনুগ্রহ করে আগে পণ্যের কালার বা সাইজ সিলেক্ট করুন।');
                info.productForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            window.openQuickCheckoutModal(info.prodId || 0, info.prodSlug || '', info.qty, info.selectedAttrs);
        }, true);
    }

    $('#wqcpClose, #wqcpOverlay').on('click', function(e) {
        if (e.target === this) {
            maybeCaptureIncompleteLead();
            $('#wqcpOverlay').attr('style', 'display:none !important;');
        }
    });

    $(document).on('click', '.wqcp-qty-plus', function() {
        const idx = parseInt($(this).data('idx'), 10);
        if (popupItems[idx]) { popupItems[idx].qty++; renderPopupItems(); updateTotals(); }
    });
    $(document).on('click', '.wqcp-qty-minus', function() {
        const idx = parseInt($(this).data('idx'), 10);
        if (popupItems[idx] && popupItems[idx].qty > 1) { popupItems[idx].qty--; renderPopupItems(); updateTotals(); }
    });

    $('#wqcpApplyCoupon').on('click', function() {
        const code = $('#wqcpCouponCode').val().trim();
        if (!code) return;
        const currentItemIds = popupItems.map(function(it) { return parseInt(it.id, 10) || 0; }).filter(Boolean);
        $.post(ajaxUrl, {
            action: 'wqcp_apply_coupon',
            coupon: code,
            phone: ($('#wqcpPhone').val() || '').trim(),
            subtotal: getRawItemsSubtotal(),
            item_ids: JSON.stringify(currentItemIds),
            nonce: wqcpNonce
        }, function(res) {
            $('#wqcpCouponMsg').show();
            if (res.success) {
                $('#wqcpDiscount').val(res.data.discount);
                $('#wqcpCouponMsg').css('color', 'green').text(res.data.message);
            } else {
                $('#wqcpDiscount').val(0);
                $('#wqcpCouponMsg').css('color', 'red').text(res.data);
            }
            updateTotals();
        });
    });

    $('#wqcpOrderForm').on('submit', function(e) {
        e.preventDefault();
        if (!popupItems.length) { alert('কোনো প্রোডাক্ট সিলেক্ট করা হয়নি।'); return false; }
        const phoneCheck = normalizeAndValidatePhone($('#wqcpPhone').val());
        $('#wqcpPhone').val(phoneCheck.digits);
        if (!phoneCheck.isValid) {
            $('#wqcpPhoneMsg').show().text('ফোন নম্বর অবশ্যই ১১ ডিজিটের সঠিক বাংলাদেশি নম্বর হতে হবে।');
            $('#wqcpPhone').focus();
            return false;
        }

        const totals = getGrandTotalValue();
        const advanceTrx = ($('#wqcpAdvanceTrxId').val() || '').trim();
        if (totals.isAdvance && !advanceTrx) {
            alert('অগ্রিম ডেলিভারি চার্জ পেমেন্টের Transaction ID (TrxID) লিখুন।');
            $('#wqcpAdvanceTrxId').focus();
            return false;
        }

        $('#wqcpPhoneMsg').hide();
        persistCustomerProfile();

        const btn = $('#wqcpSubmitBtn');
        btn.prop('disabled', true).html('⏳ Processing Order...');
        const selectedZone = $('#wqcpDeliverySelect option:selected').data('zone-name') || 'Delivery Charge';
        const totalQty = popupItems.reduce(function(s, it){ return s + parseInt(it.qty, 10); }, 0);

        $.post(ajaxUrl, {
            action: 'wqcp_create_order',
            nonce: wqcpNonce,
            items: JSON.stringify(popupItems.map(function(it){ return { product_id: it.id, qty: it.qty }; })),
            name: $('#wqcpName').val(),
            phone: phoneCheck.digits,
            alt_phone: ($('#wqcpAltPhone').length ? ($('#wqcpAltPhone').val() || '').replace(/\D/g, '') : ''),
            address: $('#wqcpAddress').val(),
            note: $('#wqcpNote').length ? $('#wqcpNote').val() : '',
            coupon: $('#wqcpCouponCode').length ? $('#wqcpCouponCode').val() : '',
            delivery: totals.delivery,
            delivery_name: selectedZone,
            delivery_slot: ($('#wqcpDeliverySlot').length ? $('#wqcpDeliverySlot').val() : ''),
            payment_method: $('#wqcpPaymentMethod').val(),
            is_advance_delivery: totals.isAdvance ? '1' : '0',
            advance_trx_id: advanceTrx
        }, function(res) {
            if (res.success) {
                firePurchaseTracking(res.data.order_id || Date.now(), res.data.total || totals.grand, totalQty);
                setTimeout(function() { window.location.href = res.data.redirect; }, 250);
            } else {
                alert(res.data || 'অর্ডার করতে সমস্যা হয়েছে। আবার চেষ্টা করুন।');
                btn.prop('disabled', false).html('🛍️ <span id="wqcpSubmitLabel">' + escapeHtml(defaultOrderText) + '</span> <span id="wqcpBtnTotalWrap" style="opacity:0.95;"></span>');
                updateTotals();
            }
        });
    });
});
