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
    const cartButtonEl = document.getElementById('add-to-cart-placeholder');

    const formatAttributeLabel = (key) => key
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());

    const formatAttributeValue = (value) => {
        if (typeof value === 'boolean') {
            return value ? 'Yes' : 'No';
        }
        return String(value);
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

    const selectVariant = (selectedButton) => {
        optionButtons.forEach((btn) => {
            const active = btn === selectedButton;
            btn.setAttribute('aria-checked', active ? 'true' : 'false');
            btn.classList.toggle('border-[#1f3a2e]', active);
            btn.classList.toggle('bg-[#edf5f0]', active);
            btn.classList.toggle('border-[#d8d2c6]', !active);
            btn.classList.toggle('bg-white', !active);
        });

        const priceFormatted = selectedButton.dataset.priceFormatted || '';
        const sku = selectedButton.dataset.sku || 'N/A';
        const availableStock = Number.parseInt(selectedButton.dataset.availableStock || '0', 10);
        const inStock = selectedButton.dataset.inStock === '1' && availableStock > 0;

        if (priceEl) {
            priceEl.textContent = priceFormatted;
        }

        if (skuEl) {
            skuEl.textContent = sku;
        }

        if (stockBadgeEl) {
            stockBadgeEl.textContent = inStock
                ? `In Stock (${availableStock} available)`
                : 'Out of Stock';
            stockBadgeEl.classList.toggle('bg-[#edf5f0]', inStock);
            stockBadgeEl.classList.toggle('text-[#1f3a2e]', inStock);
            stockBadgeEl.classList.toggle('bg-[#fdf2f1]', !inStock);
            stockBadgeEl.classList.toggle('text-[#8b2c24]', !inStock);
        }

        if (cartButtonEl) {
            cartButtonEl.textContent = inStock
                ? 'Add to Cart — Coming in Step 4'
                : 'Currently Out of Stock';
            cartButtonEl.setAttribute('disabled', 'disabled');
            cartButtonEl.setAttribute('aria-disabled', 'true');
        }

        renderAttributes(selectedButton.dataset.attributes || '{}');
    };

    optionButtons.forEach((button) => {
        button.addEventListener('click', () => selectVariant(button));
    });
});
