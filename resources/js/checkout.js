import { createReservationClock } from './reservation-clock';

/*
|--------------------------------------------------------------------------
| Shared Checkout Utilities
|--------------------------------------------------------------------------
*/

function safeInternalUrl(value) {
    if (!value) return null;

    try {
        const url = new URL(
            value,
            window.location.origin
        );

        if (
            url.origin !== window.location.origin
            || !['http:', 'https:'].includes(url.protocol)
            || url.username
            || url.password
        ) {
            return null;
        }

        return url.href;

    } catch {
        return null;
    }
}

function setElementText(element, value) {
    if (element) {
        element.textContent = value ?? '';
    }
}

function setButtonText(button, value) {
    if (!button) return;

    const label = button.querySelector('span');

    if (label) {
        label.textContent = value;
    } else {
        button.textContent = value;
    }
}

function getCsrfToken() {
    return document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content');
}


/*
|--------------------------------------------------------------------------
| Checkout Page
|--------------------------------------------------------------------------
*/

function initializeCheckout() {

    const form = document.getElementById('checkout-form');

    if (!form || form.dataset.initialized === '1') {
        return;
    }

    form.dataset.initialized = '1';

    const csrf = getCsrfToken();

    const submit = document.getElementById('checkout-submit');
    const note = document.getElementById('customer-note');
    const errorBox = document.getElementById('checkout-error');
    const token = document.getElementById('checkout-token');
    const fingerprint = document.getElementById('checkout-fingerprint');

    if (!submit || !token || !fingerprint) {
        return;
    }

    const previewUrl = safeInternalUrl(
        form.dataset.previewUrl
    );

    const cardAvailable =
        form.dataset.cardEnabled === '1';

    let requestController = null;
    let debounceTimer = null;
    let revision = 0;
    let loading = false;
    let submitting = false;
    let navigating = false;

    /*
    |--------------------------------------------------------------------------
    | Error Messages
    |--------------------------------------------------------------------------
    */

    function showError(message) {

        if (!errorBox) return;

        errorBox.textContent = message;
        errorBox.hidden = false;
    }

    function clearError() {

        if (!errorBox) return;

        errorBox.textContent = '';
        errorBox.hidden = true;
    }

    function setText(id, value) {

        const element = document.getElementById(id);

        if (element) {
            element.textContent = value ?? '—';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Checkout Button
    |--------------------------------------------------------------------------
    */

    function updateSubmitButton() {

        submit.disabled =
            loading
            || submitting
            || navigating
            || !token.value
            || !fingerprint.value
            || !cardAvailable
            || !previewUrl
            || !csrf;

        if (submitting) {

            setButtonText(
                submit,
                'Creating your order...'
            );

        } else if (loading) {

            setButtonText(
                submit,
                'Updating your order...'
            );

        } else {

            setButtonText(
                submit,
                'Continue to payment'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Invalidate Previous Checkout Quote
    |--------------------------------------------------------------------------
    */

    function invalidatePreview() {

        revision++;

        requestController?.abort();

        token.value = '';
        fingerprint.value = '';

        loading = true;

        updateSubmitButton();
    }

    /*
    |--------------------------------------------------------------------------
    | Render Checkout Products
    |--------------------------------------------------------------------------
    */

    function renderItems(items) {

        const container = document.getElementById(
            'summary-items'
        );

        if (!container || !Array.isArray(items)) {
            return;
        }

        container.replaceChildren();

        for (const item of items) {

            const article = document.createElement('article');

            article.className = 'co-product';

            const imageWrapper = document.createElement('div');

            imageWrapper.className = 'co-product-image';

            const image = document.createElement('img');

            image.alt = item.product_name || 'VTB product';

            image.loading = 'lazy';

            const imageUrl = safeInternalUrl(
                item.image_url
            );

            if (imageUrl) {
                image.src = imageUrl;
            }

            const quantity = document.createElement('span');

            quantity.className = 'co-quantity';

            quantity.textContent = item.quantity;

            imageWrapper.append(
                image,
                quantity
            );

            const info = document.createElement('div');

            info.className = 'co-product-info';

            const title = document.createElement('h3');

            title.textContent = item.product_name;

            const variant = document.createElement('p');

            variant.textContent =
                `${item.color} / ${item.size}`;

            const unitPrice = document.createElement('span');

            unitPrice.textContent =
                `${item.unit_price_formatted} each`;

            const total = document.createElement('strong');

            total.textContent = item.total_formatted;

            info.append(
                title,
                variant,
                unitPrice,
                total
            );

            article.append(
                imageWrapper,
                info
            );

            container.append(article);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Render Server Checkout Preview
    |--------------------------------------------------------------------------
    */

    function renderPreview(preview) {

        if (
            !preview
            || typeof preview.checkout_token !== 'string'
            || typeof preview.checkout_fingerprint !== 'string'
            || !/^[a-f0-9]{64}$/.test(
                preview.checkout_fingerprint
            )
            || !Array.isArray(preview.items)
            || !preview.shipping
        ) {

            throw new Error(
                'Invalid checkout information. Please refresh the page.'
            );
        }

        setText(
            'summary-item-count',
            `${preview.item_count} items`
        );

        setText(
            'summary-subtotal',
            preview.subtotal_formatted
        );

        setText(
            'summary-discount',
            preview.discount_formatted
        );

        setText(
            'summary-shipping',
            preview.shipping_fee_formatted
        );

        setText(
            'summary-tax',
            preview.tax_formatted
        );

        setText(
            'summary-total',
            preview.total_formatted
        );

        setText(
            'shipping-method',
            preview.shipping.shipping_method
        );

        setText(
            'shipping-message',
            preview.shipping.message
        );

        renderItems(preview.items);

        token.value = preview.checkout_token;

        fingerprint.value = preview.checkout_fingerprint;
    }

    /*
    |--------------------------------------------------------------------------
    | Refresh Checkout Preview
    |--------------------------------------------------------------------------
    */

    async function refreshPreview() {

        if (submitting || navigating) {
            return;
        }

        const address = form.querySelector(
            'input[name="address_id"]:checked'
        );

        if (!address) {

            loading = false;

            token.value = '';
            fingerprint.value = '';

            showError(
                'Please select a delivery address.'
            );

            updateSubmitButton();

            return;
        }

        if (!previewUrl || !csrf) {

            loading = false;

            token.value = '';
            fingerprint.value = '';

            showError(
                'Your checkout session is unavailable. Please refresh this page.'
            );

            updateSubmitButton();

            return;
        }

        requestController?.abort();

        const controller = new AbortController();

        requestController = controller;

        const currentRevision = ++revision;

        loading = true;

        token.value = '';
        fingerprint.value = '';

        updateSubmitButton();

        clearError();

        const timeout = setTimeout(() => {

            controller.abort();

        }, 30000);

        try {

            const shippingInput =
                form.querySelector(
                    'input[name="shipping_rate_id"]:checked'
                )
                || form.querySelector(
                    'select[name="shipping_rate_id"]'
                )
                || form.querySelector(
                    'input[type="hidden"][name="shipping_rate_id"]'
                );

            const payload = {

                address_id: Number(address.value),

                customer_note:
                    note?.value.trim() || null,

            };

            if (shippingInput?.value) {

                payload.shipping_rate_id =
                    Number(shippingInput.value);
            }

            const response = await fetch(previewUrl, {

                method: 'POST',

                credentials: 'same-origin',

                cache: 'no-store',

                redirect: 'error',

                signal: controller.signal,

                headers: {

                    'Content-Type': 'application/json',

                    'Accept': 'application/json',

                    'X-CSRF-TOKEN': csrf,

                    'X-Requested-With': 'XMLHttpRequest',

                },

                body: JSON.stringify(payload),

            });

            if (currentRevision !== revision) {
                return;
            }

            if (
                response.status === 419
                || response.status === 401
                || response.status === 403
            ) {

                throw new Error(
                    'Your session has expired. Please refresh this page or sign in again.'
                );
            }

            if (response.status === 429) {

                throw new Error(
                    'Too many checkout requests. Please wait a moment and try again.'
                );
            }

            const data = await response.json();

            if (currentRevision !== revision) {
                return;
            }

            /*
             * Resume an existing checkout instead
             * of creating a duplicate order.
             */

            if (
                response.status === 409
                && data.redirect_url
            ) {

                const destination = safeInternalUrl(
                    data.redirect_url
                );

                if (destination) {

                    navigating = true;

                    updateSubmitButton();

                    window.location.replace(destination);

                    return;
                }
            }

            if (
                !response.ok
                || data.success !== true
            ) {

                const errors = Object.values(
                    data.errors || {}
                ).flat();

                throw new Error(

                    errors[0]

                    || data.message

                    || 'Unable to update checkout.'

                );
            }

            renderPreview(data.checkout);

        } catch (error) {

            if (currentRevision !== revision) {
                return;
            }

            token.value = '';

            fingerprint.value = '';

            if (error.name === 'AbortError') {

                showError(
                    'Updating your checkout took too long. Please try again.'
                );

            } else {

                showError(
                    error.message
                    || 'Unable to update checkout.'
                );
            }

        } finally {

            clearTimeout(timeout);

            if (requestController === controller) {

                requestController = null;
            }

            if (currentRevision === revision) {

                loading = false;

                updateSubmitButton();
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Delivery Address Selection
    |--------------------------------------------------------------------------
    */

    form.querySelectorAll(
        'input[name="address_id"]'
    ).forEach(input => {

        input.addEventListener('change', () => {

            if (submitting || navigating) return;

            clearTimeout(debounceTimer);

            invalidatePreview();

            refreshPreview();
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Shipping Method Selection
    |--------------------------------------------------------------------------
    */

    form.addEventListener('change', event => {

        if (
            event.target.name !== 'shipping_rate_id'
            || submitting
            || navigating
        ) {
            return;
        }

        clearTimeout(debounceTimer);

        invalidatePreview();

        refreshPreview();
    });

    /*
    |--------------------------------------------------------------------------
    | Customer Order Note
    |--------------------------------------------------------------------------
    */

    note?.addEventListener('input', () => {

        if (submitting || navigating) return;

        setText(
            'note-count',
            `${note.value.length} / 500`
        );

        clearTimeout(debounceTimer);

        invalidatePreview();

        debounceTimer = setTimeout(
            refreshPreview,
            500
        );
    });

    /*
    |--------------------------------------------------------------------------
    | Create Order
    |--------------------------------------------------------------------------
    */

    form.addEventListener('submit', event => {

        if (
            loading
            || submitting
            || navigating
            || !token.value
            || !fingerprint.value
            || !cardAvailable
            || !csrf
            || !previewUrl
        ) {

            event.preventDefault();

            return;
        }

        submitting = true;

        clearTimeout(debounceTimer);

        updateSubmitButton();
    });

    /*
    |--------------------------------------------------------------------------
    | Restore Checkout After Browser Back Navigation
    |--------------------------------------------------------------------------
    */

    window.addEventListener('pageshow', event => {

        if (event.persisted) {

            window.location.reload();
        }
    });

    window.addEventListener('pagehide', () => {

        revision++;

        clearTimeout(debounceTimer);

        requestController?.abort();
    });

    updateSubmitButton();
}


/*
|--------------------------------------------------------------------------
| Payment Page
|--------------------------------------------------------------------------
*/

function initializePaymentPage() {

    const page = document.getElementById('payment-page');

    if (!page || page.dataset.initialized === '1') {
        return;
    }

    page.dataset.initialized = '1';

    const csrf = getCsrfToken();

    const timer = document.getElementById(
        'reservation-timer'
    );

    const reservationMessage = document.getElementById(
        'reservation-message'
    );

    const paymentForm = document.getElementById(
        'payment-form'
    );

    const paymentSubmit = document.getElementById(
        'payment-submit'
    );

    const verifyButton = document.getElementById(
        'verify-payment'
    );

    const statusTitle = document.getElementById(
        'payment-status-title'
    );

    const statusMessage = document.getElementById(
        'payment-status-message'
    );

    const statusUrl = safeInternalUrl(
        page.dataset.statusUrl
    );

    const verifyUrl = safeInternalUrl(
        page.dataset.verifyUrl
    );

    const hasPayment =
        page.dataset.hasPayment === '1';

    let verifying = false;

    let checking = false;

    let submitting = false;

    let finished = false;

    let underReview =
        page.dataset.review === '1';

    let requiresReconciliation = underReview;

    let serverCanPay = false;

    let statusKnown = false;

    let connectionUncertain = false;

    let pollTimer = null;

    let activeController = null;

    let cooldownUntil = 0;

    let clock = null;

    let stopped = false;

    const initialTimerColor =
        timer?.style.color || '';

    const initialReservationMessage =
        reservationMessage?.textContent || '';

    /*
    |--------------------------------------------------------------------------
    | Payment Button Protection
    |--------------------------------------------------------------------------
    */

    function updatePaymentButton() {

        if (!paymentSubmit) return;

        paymentSubmit.disabled =

            finished

            || stopped

            || submitting

            || verifying

            || checking

            || underReview

            || requiresReconciliation

            || connectionUncertain

            || !statusKnown

            || !serverCanPay

            || !csrf

            || !clock

            || clock.remaining() <= 0;

        if (submitting) {

            setButtonText(
                paymentSubmit,
                'Connecting to Paystack...'
            );
        }
    }

    function updateVerifyButton() {

        if (!verifyButton) return;

        verifyButton.disabled =

            verifying

            || checking

            || submitting

            || finished

            || stopped

            || !hasPayment

            || !verifyUrl

            || !csrf

            || performance.now() < cooldownUntil;

        setButtonText(

            verifyButton,

            verifying
                ? 'Verifying payment...'
                : 'Check payment status'

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Stop Payment Monitoring
    |--------------------------------------------------------------------------
    */

    function stopMonitoring() {

        clearTimeout(pollTimer);

        pollTimer = null;

        clock?.destroy();
    }

    /*
    |--------------------------------------------------------------------------
    | Safe Navigation
    |--------------------------------------------------------------------------
    */

    function redirectTo(value) {

        const destination = safeInternalUrl(value);

        if (!destination) {
            return false;
        }

        finished = true;

        stopMonitoring();

        updatePaymentButton();

        updateVerifyButton();

        window.location.replace(destination);

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Server-Controlled Reservation Countdown
    |--------------------------------------------------------------------------
    */

    clock = createReservationClock(

        Number(page.dataset.remaining || 0),

        (remaining, formatted) => {

            setElementText(
                timer,
                formatted
            );

            if (remaining > 0) {

                if (timer) {
                    timer.style.color = initialTimerColor;
                }

                if (!requiresReconciliation) {

                    setElementText(
                        reservationMessage,
                        initialReservationMessage
                    );
                }
            }

            updatePaymentButton();

            updateVerifyButton();
        },

        () => {

            serverCanPay = false;

            if (timer) {
                timer.style.color = '#a33c32';
            }

            setElementText(

                reservationMessage,

                hasPayment

                    ? 'Your reservation has ended. We must confirm your existing payment.'

                    : 'Your reservation has ended. Checking checkout availability.'

            );

            updatePaymentButton();

            /*
             * Ask Laravel to confirm expiry.
             * The browser cannot release inventory.
             */

            queueMicrotask(() => {

                if (!finished && !stopped) {

                    pollStatus();
                }
            });
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Apply Authoritative Server Status
    |--------------------------------------------------------------------------
    */

    function applyStatus(data, elapsedMilliseconds = 0) {

        if (!data || data.success !== true) {

            throw new Error(
                'Invalid payment status response.'
            );
        }

        statusKnown = true;

        connectionUncertain = false;

        underReview =
            data.requires_review === true;

        requiresReconciliation =
            data.requires_reconciliation === true;

        serverCanPay =
            data.can_pay === true;

        const remaining = Number(
            data.remaining_seconds
        );

        const elapsedSeconds = Math.ceil(
            elapsedMilliseconds / 1000
        );

        const correctedRemaining =
            Number.isFinite(remaining)

                ? Math.max(
                    0,
                    remaining - elapsedSeconds
                )

                : 0;

        clock.sync(correctedRemaining);

        setElementText(
            statusMessage,
            data.message
        );

        /*
        |--------------------------------------------------------------------------
        | Confirmed Payment
        |--------------------------------------------------------------------------
        */

        if (
            data.confirmed === true
            && data.payment_applied === true
        ) {

            serverCanPay = false;

            setElementText(
                statusTitle,
                'Payment confirmed'
            );

            setElementText(
                statusMessage,
                'Your VTB order has been successfully confirmed.'
            );

            if (redirectTo(data.redirect_url)) {
                return;
            }

            finished = true;

            stopMonitoring();

            updatePaymentButton();

            updateVerifyButton();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Safely Expired Order
        |--------------------------------------------------------------------------
        */

        if (
            data.can_restart_checkout === true
            && data.confirmed !== true
        ) {

            serverCanPay = false;

            setElementText(
                statusTitle,
                'Reservation released'
            );

            setElementText(
                statusMessage,
                'You can now start a new checkout.'
            );

            if (redirectTo(data.redirect_url)) {
                return;
            }

            finished = true;

            stopMonitoring();

            updatePaymentButton();

            updateVerifyButton();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Payment Under Review
        |--------------------------------------------------------------------------
        */

        if (underReview) {

            serverCanPay = false;

            setElementText(
                statusTitle,
                'Payment under review'
            );

            setElementText(
                reservationMessage,
                'Please do not make another payment.'
            );

            updatePaymentButton();

            updateVerifyButton();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Existing Payment Requires Reconciliation
        |--------------------------------------------------------------------------
        */

        if (requiresReconciliation) {

            serverCanPay = false;

            setElementText(
                statusTitle,
                'Confirming existing payment'
            );

            setElementText(
                reservationMessage,
                'Your existing transaction must be confirmed before proceeding.'
            );

            updatePaymentButton();

            updateVerifyButton();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Expired Reservation
        |--------------------------------------------------------------------------
        */

        if (data.expired === true) {

            serverCanPay = false;

            setElementText(
                statusTitle,
                'Reservation expired'
            );

            setElementText(
                reservationMessage,
                'Your reservation has ended.'
            );

            updatePaymentButton();

            updateVerifyButton();

            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Awaiting Payment
        |--------------------------------------------------------------------------
        */

        setElementText(

            statusTitle,

            hasPayment

                ? 'Awaiting payment confirmation'

                : 'Ready for payment'

        );

        updatePaymentButton();

        updateVerifyButton();
    }

    /*
    |--------------------------------------------------------------------------
    | Session Expiry
    |--------------------------------------------------------------------------
    */

    function handleSessionExpired() {

        finished = true;

        serverCanPay = false;

        connectionUncertain = true;

        stopMonitoring();

        setElementText(
            statusTitle,
            'Your session has expired'
        );

        setElementText(
            statusMessage,
            'Please sign in again to securely check your order. Do not make another payment if you have already been charged.'
        );

        updatePaymentButton();

        updateVerifyButton();
    }

    /*
    |--------------------------------------------------------------------------
    | Secure Payment API Request
    |--------------------------------------------------------------------------
    */

    async function requestPaymentStatus(
        url,
        method = 'GET'
    ) {

        if (!url) {

            throw new Error(
                'Invalid payment endpoint.'
            );
        }

        const controller = new AbortController();

        activeController = controller;

        const startedAt = performance.now();

        const timeout = setTimeout(() => {

            controller.abort();

        }, 40000);

        try {

            const headers = {

                'Accept': 'application/json',

                'X-Requested-With': 'XMLHttpRequest',

            };

            if (method === 'POST') {

                if (!csrf) {

                    throw new Error(
                        'Security token unavailable.'
                    );
                }

                headers['Content-Type'] =
                    'application/json';

                headers['X-CSRF-TOKEN'] =
                    csrf;
            }

            const response = await fetch(url, {

                method,

                credentials: 'same-origin',

                cache: 'no-store',

                redirect: 'error',

                signal: controller.signal,

                headers,

                ...(method === 'POST'

                    ? {
                        body: JSON.stringify({})
                    }

                    : {}),

            });

            if (
                response.status === 401
                || response.status === 403
                || response.status === 419
            ) {

                handleSessionExpired();

                throw new Error(
                    'Your session has expired.'
                );
            }

            if (response.status === 429) {

                const retryAfter = Number(
                    response.headers.get('Retry-After')
                );

                const seconds =

                    Number.isFinite(retryAfter)
                    && retryAfter > 0

                        ? Math.max(60, retryAfter)

                        : 60;

                cooldownUntil = performance.now()
                    + seconds * 1000;

                throw new Error(
                    'Please wait before checking your payment again.'
                );
            }

            const data = await response.json();

            if (
                !response.ok
                || data.success !== true
            ) {

                throw new Error(

                    data.message

                    || 'Payment confirmation is temporarily unavailable.'

                );
            }

            return {

                data,

                elapsedMilliseconds:
                    performance.now() - startedAt,

            };

        } finally {

            clearTimeout(timeout);

            if (activeController === controller) {

                activeController = null;
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Payment Directly With Paystack
    |--------------------------------------------------------------------------
    */

    async function verifyPayment() {

        if (
            verifying
            || checking
            || submitting
            || finished
            || stopped
            || !hasPayment
            || !verifyUrl
            || !csrf
            || performance.now() < cooldownUntil
        ) {
            return;
        }

        verifying = true;

        serverCanPay = false;

        updatePaymentButton();

        updateVerifyButton();

        setElementText(
            statusTitle,
            'Checking your payment'
        );

        setElementText(
            statusMessage,
            'Please wait while we securely confirm your payment with Paystack.'
        );

        try {

            const result = await requestPaymentStatus(

                verifyUrl,

                'POST'

            );

            if (stopped || finished) return;

            applyStatus(

                result.data,

                result.elapsedMilliseconds

            );

        } catch (error) {

            if (!finished && !stopped) {

                connectionUncertain = true;

                serverCanPay = false;

                setElementText(
                    statusTitle,
                    'Confirmation unavailable'
                );

                setElementText(

                    statusMessage,

                    error.message

                    || 'Unable to confirm your payment right now. Please check again before paying.'

                );
            }

        } finally {

            verifying = false;

            updatePaymentButton();

            updateVerifyButton();

            schedulePoll();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Poll Local Laravel Order Status
    |--------------------------------------------------------------------------
    */

    async function pollStatus() {

        if (
            finished
            || stopped
            || submitting
            || document.hidden
            || verifying
            || checking
            || !statusUrl
            || performance.now() < cooldownUntil
        ) {

            schedulePoll();

            return;
        }

        checking = true;

        updatePaymentButton();

        updateVerifyButton();

        try {

            const result = await requestPaymentStatus(

                statusUrl,

                'GET'

            );

            if (finished || stopped) return;

            applyStatus(

                result.data,

                result.elapsedMilliseconds

            );

        } catch {

            if (!finished && !stopped) {

                connectionUncertain = true;

                serverCanPay = false;

                setElementText(
                    statusMessage,
                    'We are temporarily unable to check your order status. Please wait before making a payment.'
                );
            }

        } finally {

            checking = false;

            updatePaymentButton();

            updateVerifyButton();

            schedulePoll();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Schedule Status Monitoring
    |--------------------------------------------------------------------------
    */

    function schedulePoll() {

        clearTimeout(pollTimer);

        pollTimer = null;

        if (
            finished
            || stopped
            || submitting
            || document.hidden
            || !statusUrl
        ) {
            return;
        }

        const delay = Math.max(

            10000,

            cooldownUntil - performance.now(),

            0

        );

        pollTimer = setTimeout(

            pollStatus,

            delay

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Initialize Payment Form
    |--------------------------------------------------------------------------
    */

    paymentForm?.addEventListener('submit', event => {

        if (

            submitting

            || verifying

            || checking

            || finished

            || stopped

            || underReview

            || requiresReconciliation

            || connectionUncertain

            || !statusKnown

            || !serverCanPay

            || !clock

            || clock.remaining() <= 0

            || !paymentSubmit

            || paymentSubmit.disabled

        ) {

            event.preventDefault();

            return;
        }

        submitting = true;

        clearTimeout(pollTimer);

        updatePaymentButton();

        updateVerifyButton();
    });

    /*
    |--------------------------------------------------------------------------
    | Manual Payment Verification
    |--------------------------------------------------------------------------
    */

    verifyButton?.addEventListener(

        'click',

        verifyPayment

    );

    /*
    |--------------------------------------------------------------------------
    | Browser Visibility Synchronization
    |--------------------------------------------------------------------------
    */

    document.addEventListener(

        'visibilitychange',

        () => {

            if (document.hidden) {

                clearTimeout(pollTimer);

                pollTimer = null;

                return;
            }

            if (!finished && !stopped) {

                /*
                 * Reconfirm the server deadline
                 * when the customer returns.
                 */

                statusKnown = false;

                updatePaymentButton();

                pollStatus();
            }
        }
    );

    /*
    |--------------------------------------------------------------------------
    | Browser Navigation Cleanup
    |--------------------------------------------------------------------------
    */

    window.addEventListener('pagehide', () => {

        stopped = true;

        stopMonitoring();

        activeController?.abort();
    });

    window.addEventListener('pageshow', event => {

        if (event.persisted) {

            window.location.reload();
        }
    });

    /*
    |--------------------------------------------------------------------------
    | Start Payment Monitoring
    |--------------------------------------------------------------------------
    */

    async function start() {

        updatePaymentButton();

        updateVerifyButton();

        if (!statusUrl || !csrf) {

            setElementText(
                statusTitle,
                'Payment unavailable'
            );

            setElementText(
                statusMessage,
                'Please refresh your checkout page.'
            );

            return;
        }

        /*
         * Always check the server before enabling
         * payment, including orders without a
         * previous payment attempt.
         */

        await pollStatus();

        if (finished || stopped) {
            return;
        }

        if (
            page.dataset.autoVerify === '1'
            && hasPayment
        ) {

            await verifyPayment();
        }

        schedulePoll();
    }

    start();
}


/*
|--------------------------------------------------------------------------
| Initialize Checkout
|--------------------------------------------------------------------------
*/

function bootCheckout() {

    initializeCheckout();

    initializePaymentPage();
}

if (document.readyState === 'loading') {

    document.addEventListener(

        'DOMContentLoaded',

        bootCheckout

    );

} else {

    bootCheckout();
}