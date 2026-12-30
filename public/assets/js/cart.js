'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const pageRoot = document.querySelector('[data-cart-page]');
    if (!pageRoot) {
        return;
    }

    const itemsListEl = document.getElementById('cart-items-list');
    const contentEl = document.getElementById('cart-content');
    const emptyEl = document.getElementById('cart-empty');
    const loadingEl = document.getElementById('cart-loading');
    const feedbackEl = document.getElementById('cart-feedback');
    const warningsEl = document.getElementById('cart-warnings');
    const clearButtonEl = document.getElementById('cart-clear-button');
    const summaryCountEl = document.getElementById('cart-summary-count');
    const summarySubtotalEl = document.getElementById('cart-summary-subtotal');
    const summaryTotalEl = document.getElementById('cart-summary-total');
    const badgeEls = document.querySelectorAll('[data-cart-badge]');

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';

    let isBusy = false;

    const updateBadges = (count) => {
        const value = Number.isFinite(count) && count >= 0 ? String(count) : '0';
        badgeEls.forEach((badge) => {
            badge.textContent = value;
        });
    };

    const setBusy = (busy) => {
        isBusy = busy;
        pageRoot.querySelectorAll('button, input[data-qty-input]').forEach((control) => {
            if (control instanceof HTMLButtonElement || control instanceof HTMLInputElement) {
                control.disabled = busy;
            }
        });
        if (loadingEl) {
            loadingEl.classList.toggle('hidden', !busy);
        }
    };

    const showFeedback = (kind, message) => {
        if (!feedbackEl) {
            return;
        }

        feedbackEl.textContent = message;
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
    };

    const renderWarnings = (warnings) => {
        if (!warningsEl) {
            return;
        }

        warningsEl.textContent = '';

        if (!Array.isArray(warnings) || warnings.length === 0) {
            warningsEl.classList.add('hidden');
            return;
        }

        const title = document.createElement('p');
        title.className = 'font-semibold';
        title.textContent = 'Please review your cart:';

        const list = document.createElement('ul');
        list.className = 'mt-1 list-disc pl-5 space-y-0.5';

        warnings.forEach((msg) => {
            const li = document.createElement('li');
            li.textContent = String(msg);
            list.appendChild(li);
        });

        warningsEl.appendChild(title);
        warningsEl.appendChild(list);
        warningsEl.classList.remove('hidden');
    };

    const issueMessage = (item) => {
        switch (item.stock_issue) {
            case 'inactive_product':
            case 'inactive_variant':
            case 'missing_variant':
                return 'This item is no longer available.';
            case 'out_of_stock':
                return 'Currently out of stock.';
            case 'insufficient_stock':
                return `Only ${item.available_stock} unit(s) currently available.`;
            default:
                return null;
        }
    };

    const createItemArticle = (item) => {
        const article = document.createElement('article');
        article.dataset.cartItem = '';
        article.dataset.variantId = String(item.variant_id);
        article.className = 'flex flex-col sm:flex-row gap-5 rounded-2xl border border-[#ddd7cb] bg-white p-5 shadow-sm';

        const productHref = item.product_slug ? `/products/${encodeURIComponent(item.product_slug)}` : '/products';

        const imageLink = document.createElement('a');
        imageLink.href = productHref;
        imageLink.className = 'block h-28 w-full sm:w-36 shrink-0 overflow-hidden rounded-xl bg-[#e8e3d9]';

        const img = document.createElement('img');
        img.src = item.image_url || '/assets/images/product-placeholder.svg';
        img.alt = item.product_name
            ? `${item.product_name}${item.variant_name ? ` — ${item.variant_name}` : ''}`
            : 'TrailCart product';
        img.width = 144;
        img.height = 108;
        img.loading = 'lazy';
        img.decoding = 'async';
        img.className = 'h-full w-full object-cover';
        imageLink.appendChild(img);

        const body = document.createElement('div');
        body.className = 'flex flex-1 flex-col justify-between gap-4';

        const topRow = document.createElement('div');
        topRow.className = 'flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2';

        const info = document.createElement('div');
        const category = document.createElement('p');
        category.className = 'text-xs font-semibold uppercase tracking-[0.14em] text-[#5d6560]';
        category.textContent = item.category || 'Trail Gear';

        const heading = document.createElement('h2');
        heading.className = 'mt-0.5 font-display text-lg font-bold text-[#1f3a2e]';
        if (item.product_slug) {
            const titleLink = document.createElement('a');
            titleLink.href = productHref;
            titleLink.className = 'hover:underline underline-offset-2';
            titleLink.textContent = item.product_name;
            heading.appendChild(titleLink);
        } else {
            heading.textContent = item.product_name;
        }

        const variant = document.createElement('p');
        variant.className = 'mt-0.5 text-sm text-[#4a524d]';
        variant.textContent = item.variant_name;

        const sku = document.createElement('p');
        sku.className = 'mt-1 font-mono text-xs text-[#6a726d]';
        sku.textContent = `SKU: ${item.sku}`;

        info.append(category, heading, variant, sku);

        const priceBox = document.createElement('div');
        priceBox.className = 'sm:text-right';
        const priceLabel = document.createElement('p');
        priceLabel.className = 'text-xs text-[#6a726d]';
        priceLabel.textContent = 'Unit Price';
        const priceVal = document.createElement('p');
        priceVal.className = 'font-semibold text-[#1c1f1d]';
        priceVal.textContent = item.unit_price_formatted;
        priceBox.append(priceLabel, priceVal);

        topRow.append(info, priceBox);
        body.appendChild(topRow);

        const issueText = issueMessage(item);
        if (issueText) {
            const issueBanner = document.createElement('p');
            issueBanner.className = 'rounded-lg bg-[#fdf2f1] px-3 py-1.5 text-xs font-semibold text-[#8b2c24]';
            issueBanner.textContent = issueText;
            body.appendChild(issueBanner);
        }

        const bottomRow = document.createElement('div');
        bottomRow.className = 'flex flex-wrap items-center justify-between gap-3 border-t border-[#efeae1] pt-3';

        const controls = document.createElement('div');
        controls.className = 'flex items-center gap-3';

        const stepper = document.createElement('div');
        stepper.className = 'inline-flex items-center rounded-lg border border-[#cfc8ba] bg-white overflow-hidden';

        const decBtn = document.createElement('button');
        decBtn.type = 'button';
        decBtn.dataset.qtyStep = '-1';
        decBtn.dataset.variantId = String(item.variant_id);
        decBtn.setAttribute('aria-label', `Decrease quantity for ${item.product_name}`);
        decBtn.className = 'px-3 py-1.5 text-sm font-semibold text-[#1f3a2e] hover:bg-[#f5f3ee] disabled:opacity-40 transition';
        decBtn.textContent = '−';

        const qtyInput = document.createElement('input');
        qtyInput.type = 'number';
        qtyInput.min = '1';
        qtyInput.max = '99';
        qtyInput.value = String(item.quantity);
        qtyInput.dataset.qtyInput = '';
        qtyInput.dataset.variantId = String(item.variant_id);
        qtyInput.setAttribute('aria-label', `Quantity for ${item.product_name}`);
        qtyInput.className = 'w-12 border-0 text-center text-sm font-semibold text-[#1c1f1d] focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none';

        const incBtn = document.createElement('button');
        incBtn.type = 'button';
        incBtn.dataset.qtyStep = '1';
        incBtn.dataset.variantId = String(item.variant_id);
        incBtn.setAttribute('aria-label', `Increase quantity for ${item.product_name}`);
        incBtn.className = 'px-3 py-1.5 text-sm font-semibold text-[#1f3a2e] hover:bg-[#f5f3ee] disabled:opacity-40 transition';
        incBtn.textContent = '+';

        stepper.append(decBtn, qtyInput, incBtn);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.dataset.removeItem = '';
        removeBtn.dataset.variantId = String(item.variant_id);
        removeBtn.className = 'text-xs font-semibold text-[#8b2c24] hover:underline disabled:opacity-50';
        removeBtn.textContent = 'Remove';

        controls.append(stepper, removeBtn);

        const subtotalBox = document.createElement('div');
        subtotalBox.className = 'text-right';
        const subLabel = document.createElement('p');
        subLabel.className = 'text-xs text-[#6a726d]';
        subLabel.textContent = 'Item Subtotal';
        const subVal = document.createElement('p');
        subVal.className = 'font-display text-lg font-bold text-[#1c1f1d]';
        subVal.textContent = item.line_total_formatted;
        subtotalBox.append(subLabel, subVal);

        bottomRow.append(controls, subtotalBox);
        body.appendChild(bottomRow);

        article.append(imageLink, body);
        return article;
    };

    const renderCart = (cart) => {
        if (!cart || !Array.isArray(cart.items)) {
            return;
        }

        updateBadges(cart.item_count);
        renderWarnings(cart.warnings || []);

        const isEmpty = cart.items.length === 0;

        if (emptyEl) {
            emptyEl.classList.toggle('hidden', !isEmpty);
        }
        if (contentEl) {
            contentEl.classList.toggle('hidden', isEmpty);
        }
        if (clearButtonEl) {
            clearButtonEl.classList.toggle('hidden', isEmpty);
        }

        if (itemsListEl) {
            itemsListEl.textContent = '';
            cart.items.forEach((item) => {
                itemsListEl.appendChild(createItemArticle(item));
            });
        }

        if (summaryCountEl) {
            summaryCountEl.textContent = String(cart.item_count);
        }
        if (summarySubtotalEl) {
            summarySubtotalEl.textContent = cart.subtotal_formatted;
        }
        if (summaryTotalEl) {
            summaryTotalEl.textContent = cart.total_formatted;
        }
    };

    const requestJson = async (url, options = {}) => {
        const headers = Object.assign(
            {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            options.headers || {}
        );

        const response = await fetch(url, Object.assign({}, options, { headers }));
        let data = null;

        try {
            data = await response.json();
        } catch {
            return {
                ok: false,
                status: response.status,
                error: 'Received an unexpected response from the server. Please refresh and try again.',
            };
        }

        if (!response.ok || !data || data.ok !== true) {
            return {
                ok: false,
                status: response.status,
                error: data && typeof data.error === 'string'
                    ? data.error
                    : 'Unable to update your cart right now.',
            };
        }

        return { ok: true, data };
    };

    const refreshCart = async () => {
        const result = await requestJson('/api/cart', { method: 'GET' });
        if (result.ok && result.data.cart) {
            renderCart(result.data.cart);
        }
    };

    const updateQuantity = async (variantId, quantity) => {
        if (isBusy) {
            return;
        }

        setBusy(true);
        try {
            const result = await requestJson(`/api/cart/items/${encodeURIComponent(variantId)}`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ quantity }),
            });

            if (!result.ok) {
                showFeedback('error', result.error);
                await refreshCart();
                return;
            }

            renderCart(result.data.cart);
            showFeedback('success', result.data.message || 'Quantity updated.');
        } catch {
            showFeedback('error', 'Network error while updating quantity. Please try again.');
        } finally {
            setBusy(false);
        }
    };

    const removeItem = async (variantId) => {
        if (isBusy) {
            return;
        }

        setBusy(true);
        try {
            const result = await requestJson(`/api/cart/items/${encodeURIComponent(variantId)}`, {
                method: 'DELETE',
            });

            if (!result.ok) {
                showFeedback('error', result.error);
                return;
            }

            renderCart(result.data.cart);
            showFeedback('success', result.data.message || 'Item removed from cart.');
        } catch {
            showFeedback('error', 'Network error while removing item. Please try again.');
        } finally {
            setBusy(false);
        }
    };

    if (itemsListEl) {
        itemsListEl.addEventListener('click', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) {
                return;
            }

            const stepButton = target.closest('[data-qty-step]');
            if (stepButton instanceof HTMLButtonElement) {
                const variantId = stepButton.dataset.variantId;
                const delta = Number.parseInt(stepButton.dataset.qtyStep || '0', 10);
                const article = stepButton.closest('[data-cart-item]');
                const input = article ? article.querySelector('[data-qty-input]') : null;
                if (!variantId || !(input instanceof HTMLInputElement)) {
                    return;
                }

                const current = Number.parseInt(input.value, 10) || 1;
                const next = Math.max(1, current + delta);
                if (next === current && delta < 0) {
                    return;
                }
                updateQuantity(variantId, next);
                return;
            }

            const removeButton = target.closest('[data-remove-item]');
            if (removeButton instanceof HTMLButtonElement) {
                const variantId = removeButton.dataset.variantId;
                if (variantId) {
                    removeItem(variantId);
                }
            }
        });

        itemsListEl.addEventListener('change', (event) => {
            const target = event.target;
            if (!(target instanceof HTMLInputElement) || !target.hasAttribute('data-qty-input')) {
                return;
            }

            const variantId = target.dataset.variantId;
            const quantity = Number.parseInt(target.value, 10);
            if (!variantId) {
                return;
            }

            if (Number.isNaN(quantity) || quantity < 1) {
                showFeedback('error', 'Quantity must be a positive whole number.');
                refreshCart();
                return;
            }

            updateQuantity(variantId, quantity);
        });
    }

    if (clearButtonEl) {
        clearButtonEl.addEventListener('click', async () => {
            if (isBusy) {
                return;
            }

            setBusy(true);
            try {
                const result = await requestJson('/api/cart', { method: 'DELETE' });
                if (!result.ok) {
                    showFeedback('error', result.error);
                    return;
                }

                renderCart(result.data.cart);
                showFeedback('success', result.data.message || 'Your cart has been cleared.');
            } catch {
                showFeedback('error', 'Network error while clearing cart. Please try again.');
            } finally {
                setBusy(false);
            }
        });
    }
});
