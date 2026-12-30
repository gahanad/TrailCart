'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const detailRoot = document.querySelector('[data-product-detail]');
    if (!detailRoot) {
        return;
    }

    const optionButtons = detailRoot.querySelectorAll('[data-variant-option]');
    if (optionButtons.length === 0) {
        return;
    }

    const priceEl = document.getElementById('selected-variant-price');
    const skuEl = document.getElementById('selected-variant-sku');
    const stockBadgeEl = document.getElementById('selected-variant-stock-badge');
    const attributesEl = document.getElementById('selected-variant-attributes');
    const cartButtonEl = document.getElementById('add-to-cart-button');
    const qtyInputEl = document.getElementById('product-quantity');
    const qtyDecreaseEl = document.getElementById('qty-decrease');
    const qtyIncreaseEl = document.getElementById('qty-increase');
    const feedbackEl = document.getElementById('add-to-cart-feedback');
    const badgeEls = document.querySelectorAll('[data-cart-badge]');

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';

    let selectedVariantId = cartButtonEl ? cartButtonEl.dataset.variantId || '' : '';
    let selectedMaxQty = 99;
    let selectedInStock = false;
    let isSubmitting = false;

    const getInitialSelected = () => {
        const checked = Array.from(optionButtons).find((btn) => btn.getAttribute('aria-checked') === 'true');
        return checked || optionButtons[0];
    };

    const formatAttributeLabel = (key) => key
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());

    const formatAttributeValue = (value) => {
        if (typeof value === 'boolean') {
            return value ? 'Yes' : 'No';
        }
        return String(value);
    };

    const updateCartBadges = (count) => {
        const safeCount = Number.isFinite(count) && count >= 0 ? String(count) : '0';
        badgeEls.forEach((badge) => {
            badge.textContent = safeCount;
        });
    };

    const showFeedback = (kind, message, includeCartLink = false) => {
        if (!feedbackEl) {
            return;
        }

        feedbackEl.textContent = '';
        feedbackEl.classList.remove(
            'hidden',
            'border-[#b9d4c2]',
            'bg-[#edf5f0]',
            'text-[#1f3a2e]',
            'border-[#e6b9b4]',
            'bg-[#fdf2f1]',
            'text-[#8b2c24]'
        );

        if (kind === 'success') {
            feedbackEl.classList.add('border-[#b9d4c2]', 'bg-[#edf5f0]', 'text-[#1f3a2e]');
        } else {
            feedbackEl.classList.add('border-[#e6b9b4]', 'bg-[#fdf2f1]', 'text-[#8b2c24]');
        }

        const span = document.createElement('span');
        span.textContent = message;
        feedbackEl.appendChild(span);

        if (includeCartLink) {
            const spacer = document.createTextNode(' ');
            const link = document.createElement('a');
            link.href = '/cart';
            link.className = 'font-semibold underline underline-offset-2 hover:text-[#2e5241]';
            link.textContent = 'View Cart';
            feedbackEl.appendChild(spacer);
            feedbackEl.appendChild(link);
        }
    };

    const clampQuantity = () => {
        if (!(qtyInputEl instanceof HTMLInputElement)) {
            return 1;
        }

        const raw = Number.parseInt(qtyInputEl.value, 10);
        const maxVal = Math.max(1, selectedMaxQty);
        const clamped = Number.isNaN(raw) || raw < 1 ? 1 : Math.min(raw, maxVal);
        qtyInputEl.value = String(clamped);
        return clamped;
    };

    const renderAttributes = (rawJson) => {
        if (!attributesEl) {
            return;
        }

        let parsed = {};
        try {
            parsed = JSON.parse(rawJson || '{}');
        } catch {
            parsed = {};
        }

        attributesEl.textContent = '';

        Object.entries(parsed).forEach(([key, value]) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'flex justify-between gap-2 sm:block';

            const dt = document.createElement('dt');
            dt.className = 'text-xs text-[#6a726d]';
            dt.textContent = formatAttributeLabel(key);

            const dd = document.createElement('dd');
            dd.className = 'font-medium text-[#1c1f1d]';
            dd.textContent = formatAttributeValue(value);

            wrapper.appendChild(dt);
            wrapper.appendChild(dd);
            attributesEl.appendChild(wrapper);
        });
    };

    const syncControlsState = () => {
        const disabled = isSubmitting || !selectedInStock;

        if (cartButtonEl) {
            cartButtonEl.disabled = disabled;
            cartButtonEl.setAttribute('aria-disabled', disabled ? 'true' : 'false');
            if (isSubmitting) {
                cartButtonEl.textContent = 'Adding…';
            } else {
                cartButtonEl.textContent = selectedInStock ? 'Add to Cart' : 'Currently Out of Stock';
            }
        }

        if (qtyInputEl instanceof HTMLInputElement) {
            qtyInputEl.disabled = disabled;
            qtyInputEl.max = String(Math.max(1, selectedMaxQty));
        }

        if (qtyDecreaseEl instanceof HTMLButtonElement) {
            qtyDecreaseEl.disabled = disabled;
        }

        if (qtyIncreaseEl instanceof HTMLButtonElement) {
            qtyIncreaseEl.disabled = disabled;
        }
    };

    const selectVariant = (selectedButton) => {
        optionButtons.forEach((btn) => {
            const active = btn === selectedButton;
            btn.setAttribute('aria-checked', active ? 'true' : 'false');
            btn.classList.toggle('border-[#1f3a2e]', active);
            btn.classList.toggle('bg-[#edf5f0]', active);
            btn.classList.toggle('border-[#d8d2c6]', !active);
            btn.classList.toggle('bg-white', !active);
        });

        selectedVariantId = selectedButton.dataset.variantId || '';
        const priceFormatted = selectedButton.dataset.priceFormatted || '';
        const sku = selectedButton.dataset.sku || 'N/A';
        const availableStock = Number.parseInt(selectedButton.dataset.availableStock || '0', 10);
        selectedInStock = selectedButton.dataset.inStock === '1' && availableStock > 0;
        selectedMaxQty = Math.min(99, Math.max(1, availableStock));

        if (priceEl) {
            priceEl.textContent = priceFormatted;
        }

        if (skuEl) {
            skuEl.textContent = sku;
        }

        if (stockBadgeEl) {
            stockBadgeEl.textContent = selectedInStock
                ? `In Stock (${availableStock} available)`
                : 'Out of Stock';
            stockBadgeEl.classList.toggle('bg-[#edf5f0]', selectedInStock);
            stockBadgeEl.classList.toggle('text-[#1f3a2e]', selectedInStock);
            stockBadgeEl.classList.toggle('bg-[#fdf2f1]', !selectedInStock);
            stockBadgeEl.classList.toggle('text-[#8b2c24]', !selectedInStock);
        }

        if (cartButtonEl) {
            cartButtonEl.dataset.variantId = selectedVariantId;
        }

        if (qtyInputEl instanceof HTMLInputElement) {
            clampQuantity();
        }

        renderAttributes(selectedButton.dataset.attributes || '{}');
        syncControlsState();
    };

    const initial = getInitialSelected();
    if (initial) {
        selectVariant(initial);
    }

    optionButtons.forEach((button) => {
        button.addEventListener('click', () => selectVariant(button));
    });

    if (qtyDecreaseEl && qtyInputEl instanceof HTMLInputElement) {
        qtyDecreaseEl.addEventListener('click', () => {
            const current = Number.parseInt(qtyInputEl.value, 10) || 1;
            qtyInputEl.value = String(Math.max(1, current - 1));
        });
    }

    if (qtyIncreaseEl && qtyInputEl instanceof HTMLInputElement) {
        qtyIncreaseEl.addEventListener('click', () => {
            const current = Number.parseInt(qtyInputEl.value, 10) || 1;
            qtyInputEl.value = String(Math.min(selectedMaxQty, current + 1));
        });
    }

    if (qtyInputEl instanceof HTMLInputElement) {
        qtyInputEl.addEventListener('change', clampQuantity);
    }

    if (cartButtonEl) {
        cartButtonEl.addEventListener('click', async () => {
            if (isSubmitting || !selectedInStock || !selectedVariantId) {
                return;
            }

            const quantity = clampQuantity();
            isSubmitting = true;
            syncControlsState();

            try {
                const response = await fetch('/api/cart/items', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        variant_id: Number.parseInt(selectedVariantId, 10),
                        quantity,
                    }),
                });

                let data = null;
                try {
                    data = await response.json();
                } catch {
                    showFeedback('error', 'Unexpected response from the server. Please try again.');
                    return;
                }

                if (!response.ok || !data || data.ok !== true) {
                    const errMsg = data && typeof data.error === 'string'
                        ? data.error
                        : 'Could not add this item to your cart.';
                    showFeedback('error', errMsg);
                    return;
                }

                if (data.cart && typeof data.cart.item_count === 'number') {
                    updateCartBadges(data.cart.item_count);
                }

                // Fire GA4 add_to_cart strictly after authoritative server success
                if (typeof window.trailcartTrack === 'function' && data.added_item && typeof data.added_item === 'object') {
                    const added = data.added_item;
                    const unitPrice = Number(added.price);
                    const qty = Number(added.quantity);
                    if (Number.isFinite(unitPrice) && Number.isFinite(qty) && qty > 0) {
                        const gaItem = {
                            item_id: String(added.item_id || ''),
                            item_name: String(added.item_name || ''),
                            price: unitPrice,
                            quantity: qty,
                        };
                        if (added.item_category) {
                            gaItem.item_category = String(added.item_category);
                        }
                        if (added.item_variant) {
                            gaItem.item_variant = String(added.item_variant);
                        }
                        window.trailcartTrack('add_to_cart', {
                            currency: String(added.currency || 'INR'),
                            value: Math.round(unitPrice * qty * 100) / 100,
                            items: [gaItem],
                        });
                    }
                }

                const okMsg = typeof data.message === 'string'
                    ? data.message
                    : 'Added to your cart.';
                showFeedback('success', okMsg, true);
            } catch {
                showFeedback('error', 'Network error while updating your cart. Please check your connection and try again.');
            } finally {
                isSubmitting = false;
                syncControlsState();
            }
        });
    }
});
