'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';

    const setBanner = (el, kind, message) => {
        if (!el) {
            return;
        }
        el.textContent = message;
        el.classList.remove(
            'hidden',
            'border-[#b9d4c2]',
            'bg-[#edf5f0]',
            'text-[#1f3a2e]',
            'border-[#e6b9b4]',
            'bg-[#fdf2f1]',
            'text-[#8b2c24]',
            'border-[#e3c29b]',
            'bg-[#fcf6ed]',
            'text-[#7a4b17]'
        );

        if (kind === 'success') {
            el.classList.add('border-[#b9d4c2]', 'bg-[#edf5f0]', 'text-[#1f3a2e]');
        } else if (kind === 'warning') {
            el.classList.add('border-[#e3c29b]', 'bg-[#fcf6ed]', 'text-[#7a4b17]');
        } else {
            el.classList.add('border-[#e6b9b4]', 'bg-[#fdf2f1]', 'text-[#8b2c24]');
        }
    };

    const postJson = async (url, payload) => {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(payload),
        });

        let data = null;
        try {
            data = await response.json();
        } catch {
            return {
                ok: false,
                status: response.status,
                data: { error: 'Unexpected response from the server. Please refresh and check your order status.' },
            };
        }

        return { ok: response.ok && data && data.ok === true, status: response.status, data };
    };

    const openRazorpayCheckout = (orderNumber, rzp, prefill, redirectUrl, feedbackEl, onDone) => {
        if (typeof window.Razorpay !== 'function') {
            setBanner(feedbackEl, 'error', 'Razorpay Checkout failed to load. Check your connection and try again from your order page.');
            onDone();
            return;
        }

        let callbackHandled = false;

        const options = {
            key: rzp.key_id,
            amount: rzp.amount,
            currency: rzp.currency || 'INR',
            name: 'TrailCart',
            description: rzp.description || `TrailCart Order ${orderNumber}`,
            order_id: rzp.razorpay_order_id,
            prefill: prefill || {},
            theme: { color: '#1f3a2e' },
            handler: async (response) => {
                if (callbackHandled) {
                    return;
                }
                callbackHandled = true;
                setBanner(feedbackEl, 'warning', 'Verifying your payment signature with the server…');

                try {
                    const verifyResult = await postJson('/api/payments/verify', {
                        order_number: orderNumber,
                        razorpay_order_id: response.razorpay_order_id,
                        razorpay_payment_id: response.razorpay_payment_id,
                        razorpay_signature: response.razorpay_signature,
                    });

                    if (verifyResult.ok) {
                        window.location.href = verifyResult.data.redirect_url || redirectUrl;
                        return;
                    }

                    setBanner(feedbackEl, 'error', verifyResult.data.error || 'Payment verification failed.');
                } catch {
                    setBanner(feedbackEl, 'error', 'Network error while verifying payment. Please refresh your order page.');
                } finally {
                    onDone();
                }
            },
            modal: {
                ondismiss: () => {
                    if (!callbackHandled) {
                        setBanner(feedbackEl, 'warning', 'Checkout closed. Your order remains pending — you can safely retry payment anytime.');
                        onDone();
                    }
                },
            },
        };

        const instance = new window.Razorpay(options);
        instance.on('payment.failed', async () => {
            if (callbackHandled) {
                return;
            }
            callbackHandled = true;
            try {
                await postJson('/api/payments/failed', {
                    order_number: orderNumber,
                    razorpay_order_id: rzp.razorpay_order_id,
                });
            } catch {
                // Non-blocking audit call
            }
            setBanner(feedbackEl, 'error', 'Payment failed or was declined. No charge was confirmed; you can retry from your order page.');
            onDone();
        });

        instance.open();
    };

    // --- Checkout form submission ---
    const checkoutForm = document.getElementById('checkout-form');
    const payButton = document.getElementById('pay-now-button');
    const checkoutFeedback = document.getElementById('checkout-feedback');

    if (checkoutForm instanceof HTMLFormElement && payButton instanceof HTMLButtonElement) {
        let isSubmitting = false;
        const originalLabel = payButton.textContent || 'Pay Now';

        const clearFieldErrors = () => {
            checkoutForm.querySelectorAll('[data-field-error]').forEach((el) => {
                el.textContent = '';
                el.classList.add('hidden');
            });
        };

        const showFieldErrors = (errors) => {
            if (!errors || typeof errors !== 'object') {
                return;
            }
            Object.entries(errors).forEach(([field, message]) => {
                const target = checkoutForm.querySelector(`[data-field-error="${field}"]`);
                if (target) {
                    target.textContent = String(message);
                    target.classList.remove('hidden');
                }
            });
        };

        const resetButton = () => {
            isSubmitting = false;
            payButton.disabled = false;
            payButton.textContent = originalLabel;
        };

        checkoutForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (isSubmitting || payButton.disabled) {
                return;
            }

            clearFieldErrors();
            isSubmitting = true;
            payButton.disabled = true;
            payButton.textContent = 'Preparing payment…';

            const formData = new FormData(checkoutForm);
            const payload = {
                shipping_name: String(formData.get('shipping_name') || '').trim(),
                shipping_phone: String(formData.get('shipping_phone') || '').trim(),
                shipping_address_line: String(formData.get('shipping_address_line') || '').trim(),
                shipping_city: String(formData.get('shipping_city') || '').trim(),
                shipping_state: String(formData.get('shipping_state') || '').trim(),
                shipping_postal_code: String(formData.get('shipping_postal_code') || '').trim(),
            };

            try {
                const result = await postJson('/api/checkout/orders', payload);

                if (!result.ok) {
                    showFieldErrors(result.data && result.data.errors);
                    const msg = result.data && typeof result.data.error === 'string'
                        ? result.data.error
                        : 'Unable to initialize checkout.';

                    if (result.data && result.data.redirect_url) {
                        setBanner(checkoutFeedback, 'warning', `${msg} Redirecting to your pending order…`);
                        setTimeout(() => {
                            window.location.href = result.data.redirect_url;
                        }, 1800);
                        return;
                    }

                    setBanner(checkoutFeedback, 'error', msg);
                    resetButton();
                    return;
                }

                openRazorpayCheckout(
                    result.data.order_number,
                    result.data.razorpay,
                    result.data.prefill,
                    result.data.redirect_url,
                    checkoutFeedback,
                    resetButton
                );
            } catch {
                setBanner(checkoutFeedback, 'error', 'Network error while creating your order. Please try again.');
                resetButton();
            }
        });
    }

    // --- Retry payment button on order confirmation page ---
    const retryButton = document.getElementById('retry-payment-button');
    const orderFeedback = document.getElementById('order-payment-feedback');

    if (retryButton instanceof HTMLButtonElement) {
        let isRetrying = false;
        const originalRetryLabel = retryButton.textContent || 'Complete / Retry Payment';

        const resetRetry = () => {
            isRetrying = false;
            retryButton.disabled = false;
            retryButton.textContent = originalRetryLabel;
        };

        retryButton.addEventListener('click', async () => {
            if (isRetrying) {
                return;
            }
            const orderNumber = retryButton.dataset.orderNumber || '';
            if (!orderNumber) {
                return;
            }

            isRetrying = true;
            retryButton.disabled = true;
            retryButton.textContent = 'Opening payment…';

            try {
                const result = await postJson(`/api/payments/orders/${encodeURIComponent(orderNumber)}/razorpay`, {});
                if (!result.ok) {
                    setBanner(orderFeedback, 'error', result.data.error || 'Unable to start payment.');
                    resetRetry();
                    return;
                }

                openRazorpayCheckout(
                    orderNumber,
                    result.data.razorpay,
                    result.data.prefill,
                    `/orders/${encodeURIComponent(orderNumber)}`,
                    orderFeedback,
                    resetRetry
                );
            } catch {
                setBanner(orderFeedback, 'error', 'Network error while opening Razorpay. Please try again.');
                resetRetry();
            }
        });
    }
});
