'use strict';

(() => {
    const metaEl = document.querySelector('meta[name="ga4-measurement-id"]');
    const measurementId = metaEl ? (metaEl.getAttribute('content') || '').trim() : '';
    const isValidId = /^G-[A-Z0-9]{4,20}$/.test(measurementId);

    if (!isValidId) {
        // Safe no-op when GA4_MEASUREMENT_ID is not configured
        window.trailcartTrack = () => false;
        return;
    }

    window.dataLayer = window.dataLayer || [];
    if (typeof window.gtag !== 'function') {
        window.gtag = function gtag() {
            window.dataLayer.push(arguments);
        };
    }

    window.gtag('js', new Date());
    window.gtag('config', measurementId, {
        send_page_view: true,
    });

    window.trailcartTrack = (eventName, params = {}) => {
        if (typeof eventName !== 'string' || eventName.trim() === '') {
            return false;
        }
        if (typeof window.gtag !== 'function') {
            return false;
        }
        window.gtag('event', eventName, params && typeof params === 'object' ? params : {});
        return true;
    };

    const dispatchServerEvents = () => {
        const nodes = document.querySelectorAll('script[type="application/json"][data-ga4-event]');
        nodes.forEach((node) => {
            try {
                const payload = JSON.parse(node.textContent || '{}');
                if (
                    payload
                    && typeof payload.event === 'string'
                    && payload.params
                    && typeof payload.params === 'object'
                ) {
                    window.trailcartTrack(payload.event, payload.params);
                }
            } catch {
                // Ignore malformed analytics payload without breaking storefront UX
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', dispatchServerEvents);
    } else {
        dispatchServerEvents();
    }
})();
