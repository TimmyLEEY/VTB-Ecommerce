
function initialisePaymentProcessing() {

    const page = document.getElementById('payment-processing');

    if (!page) return;

    if (page.dataset.initialised === '1') return;

    page.dataset.initialised = '1';

    const statusUrl = page.dataset.statusUrl;
    const verifyUrl = page.dataset.verifyUrl;
    const confirmationUrl = page.dataset.confirmationUrl;

    const hasPayment = page.dataset.hasPayment === '1';

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content;

    const title = document.getElementById('vp-title');
    const description = document.getElementById('vp-description');
    const statusText = document.getElementById('vp-status-text');
    const notice = document.getElementById('vp-notice');

    const retryButton = document.getElementById('vp-retry');
    const confirmationButton = document.getElementById('vp-confirmation');
    const restartButton = document.getElementById('vp-restart');

    const lockIcon = document.getElementById('vp-lock-icon');
    const successIcon = document.getElementById('vp-success-icon');

    let timer = null;
    let busy = false;
    let stopped = false;
    let attempts = 0;
    let activeController = null;
    let retryAfter = 0;

    const maximumAttempts = 7;

    const retryDelays = [
        3000,
        5000,
        10000,
        20000,
        30000,
        60000
    ];

    /* ==========================================
       REQUEST HANDLER
    ========================================== */

    async function request(url, method = 'GET') {

        const controller = new AbortController();

        activeController = controller;

        const timeout = setTimeout(() => {
            controller.abort();
        }, 40000);

        try {

            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            };

            if (method === 'POST') {

                headers['Content-Type'] = 'application/json';
                headers['X-CSRF-TOKEN'] = csrfToken;

            }

            const response = await fetch(url, {

                method,
                headers,

                credentials: 'same-origin',
                cache: 'no-store',

                signal: controller.signal,

                ...(method === 'POST'
                    ? { body: JSON.stringify({}) }
                    : {})

            });

            if (
                response.status === 401 ||
                response.status === 419 ||
                response.status === 403 ||
                response.redirected
            ) {

                const error = new Error(
                    'Your session may have expired. Refresh this page or sign in again.'
                );

                error.terminal = true;

                throw error;

            }

            if (response.status === 429) {

                const header = response.headers.get('Retry-After');

                const seconds = Number(header);

                const delay = header && Number.isFinite(seconds)
                    ? Math.max(30, seconds) * 1000
                    : Math.max(
                        30000,
                        Date.parse(header || '') - Date.now() || 60000
                    );

                retryAfter = Date.now() + delay;

                throw new Error(
                    'Please wait while we confirm your payment.'
                );

            }

            if (!response.ok) {

                throw new Error(
                    'Payment verification is temporarily unavailable.'
                );

            }

            const data = await response.json();

            if (data.success !== true) {

                throw new Error(
                    data.message || 'Unable to confirm payment.'
                );

            }

            return data;

        } finally {

            clearTimeout(timeout);

            activeController = null;

        }

    }

    /* ==========================================
       STOP VERIFICATION
    ========================================== */

    function stopVerification() {

        stopped = true;

        clearTimeout(timer);

        timer = null;

    }

    /* ==========================================
       SUCCESSFUL PAYMENT
    ========================================== */

    function showSuccess() {

        stopVerification();

        page.dataset.state = 'confirmed';

        title.textContent = 'Payment successful.';

        description.textContent =
            'Your payment has been verified and your order is confirmed.';

        statusText.textContent =
            'Redirecting to your order confirmation...';

        notice.textContent =
            'Thank you for shopping with VTB.';

        lockIcon.hidden = true;
        successIcon.hidden = false;

        retryButton.hidden = true;
        restartButton.hidden = true;
        confirmationButton.hidden = false;

        setTimeout(() => {

            window.location.replace(confirmationUrl);

        }, 1200);

    }

    /* ==========================================
       ADDITIONAL PAYMENT CONFIRMATION
    ========================================== */

    function showConfirming() {

        page.dataset.state = 'processing';

        title.textContent =
            "We're confirming your payment.";

        description.textContent =
            'We are checking your transaction securely before confirming your order.';

        statusText.textContent =
            'Additional payment verification in progress...';

        notice.textContent =
            'Please do not make another payment. Your transaction is being checked.';

        retryButton.hidden = true;
        restartButton.hidden = true;
        confirmationButton.hidden = true;

    }

    /* ==========================================
       PAYMENT REVIEW
    ========================================== */

    function showReview(data = {}) {

        stopVerification();

        page.dataset.state = 'review';

        title.textContent =
            'Your payment requires confirmation.';

        description.textContent =
            data.message ||
            'Your transaction requires additional confirmation before your order can be completed.';

        statusText.textContent =
            'Payment reconciliation required';

        notice.textContent =
            'Please do not pay for this order again. You can check your payment status shortly or contact customer support.';

        retryButton.hidden = false;
        retryButton.disabled = false;

        restartButton.hidden = true;
        confirmationButton.hidden = true;

    }

    /* ==========================================
       WAITING / CONNECTION FAILURE
    ========================================== */

    function showWaiting(message) {

        stopVerification();

        page.dataset.state = 'waiting';

        title.textContent =
            'Payment confirmation pending.';

        description.textContent =
            message ||
            'We have not yet received final payment confirmation.';

        statusText.textContent =
            'You can check your payment status again.';

        notice.textContent =
            'If you have already paid, do not make another payment for this order.';

        retryButton.hidden = false;
        retryButton.disabled = false;

        restartButton.hidden = true;
        confirmationButton.hidden = true;

    }

    /* ==========================================
       EXPIRED CHECKOUT
    ========================================== */

    function showExpired() {

        stopVerification();

        page.dataset.state = 'expired';

        title.textContent =
            'Your reservation has expired.';

        description.textContent =
            'This checkout has ended. You can start a new checkout.';

        statusText.textContent =
            'Reservation ended';

        notice.textContent =
            'Your previous checkout is no longer active.';

        retryButton.hidden = true;
        restartButton.hidden = false;
        confirmationButton.hidden = true;

    }

    /* ==========================================
       HANDLE SERVER RESPONSE
    ========================================== */

    function handleResult(data, finalCheck = false) {

        // Only the backend can confirm payment.

        if (data.confirmed === true) {

            showSuccess();

            return true;

        }

        // Never restart checkout while an existing
        // payment requires reconciliation.

        if (
            data.requires_review === true ||
            data.requires_reconciliation === true
        ) {

            if (finalCheck && attempts >= maximumAttempts) {

                showReview(data);

                return true;

            }

            showConfirming();

            return false;

        }

        if (data.can_restart_checkout === true) {

            showExpired();

            return true;

        }

        statusText.textContent =
            data.message || 'Awaiting payment confirmation...';

        return false;

    }

    /* ==========================================
       SCHEDULE NEXT VERIFICATION
    ========================================== */

    function scheduleNext() {

        if (stopped) return;

        clearTimeout(timer);

        if (attempts >= maximumAttempts) {

            showWaiting(
                'Automatic verification has not received a final response. Please check your payment status again shortly.'
            );

            return;

        }

        if (document.hidden) return;

        const delay = Math.max(

            retryDelays[
                Math.min(
                    Math.max(attempts - 1, 0),
                    retryDelays.length - 1
                )
            ],

            retryAfter - Date.now()

        );

        timer = setTimeout(verifyPayment, delay);

    }

    /* ==========================================
       VERIFY PAYMENT
    ========================================== */

    async function verifyPayment() {

        if (busy || stopped || document.hidden) return;

        if (Date.now() < retryAfter) {

            scheduleNext();

            return;

        }

        busy = true;

        attempts++;

        retryButton.disabled = true;

        showConfirming();

        try {

            /*
             * First check the local database.
             *
             * A review status must not prevent
             * an independent verification request.
             */

            const localStatus = await request(statusUrl);

            if (stopped) return;

            if (handleResult(localStatus)) return;

            /*
             * Ask the backend to independently verify.
             *
             * PaymentService determines whether
             * automatic recovery is permitted.
             */

            if (hasPayment) {

                const verifiedStatus = await request(
                    verifyUrl,
                    'POST'
                );

                if (stopped) return;

                if (handleResult(verifiedStatus, true)) return;

            } else {

                showWaiting(
                    'No payment attempt has been recorded for this order.'
                );

                return;

            }

        } catch (error) {

            if (stopped) return;

            console.error(
                'VTB payment verification:',
                error
            );

            if (error.terminal) {

                showWaiting(error.message);

                return;

            }

            statusText.textContent =
                error.message ||
                'Connection interrupted. Retrying...';

        } finally {

            busy = false;

            retryButton.disabled = false;

            if (!stopped) {

                scheduleNext();

            }

        }

    }

    /* ==========================================
       MANUAL RETRY
    ========================================== */

    retryButton.addEventListener('click', async () => {

        if (busy) return;

        if (Date.now() < retryAfter) {

            statusText.textContent =
                'Please wait before checking your payment again.';

            return;

        }

        clearTimeout(timer);

        stopped = false;

        attempts = 0;

        await verifyPayment();

    });

    /* ==========================================
       PAUSE WHEN TAB IS HIDDEN
    ========================================== */

    document.addEventListener('visibilitychange', () => {

        if (document.hidden) {

            clearTimeout(timer);

        } else if (!stopped && !busy) {

            verifyPayment();

        }

    });

    /* ==========================================
       PAGE CLEANUP
    ========================================== */

    window.addEventListener('pagehide', () => {

        stopVerification();

        activeController?.abort();

    });

    window.addEventListener('pageshow', (event) => {

        if (event.persisted) {

            window.location.reload();

        }

    });

    /* ==========================================
       START AUTOMATIC VERIFICATION
    ========================================== */

    if (
        !statusUrl ||
        !verifyUrl ||
        !confirmationUrl ||
        !csrfToken
    ) {

        showWaiting(
            'Payment verification could not be initialized. Please refresh this page.'
        );

        return;

    }

    verifyPayment();

}


/* ==========================================
   INITIALIZE
========================================== */

if (document.readyState === 'loading') {

    document.addEventListener(
        'DOMContentLoaded',
        initialisePaymentProcessing
    );

} else {

    initialisePaymentProcessing();

}
