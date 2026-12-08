'use strict';

document.addEventListener('DOMContentLoaded', function () {

    const page = document.querySelector('.vs-page');

    if (!page) {
        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Normalize country codes
    |--------------------------------------------------------------------------
    */

    page.querySelectorAll('.vs-country-code').forEach(function (input) {

        input.addEventListener('input', function () {

            input.value = input.value
                .toUpperCase()
                .replace(/[^A-Z]/g, '')
                .slice(0, 2);

        });

    });

    /*
    |--------------------------------------------------------------------------
    | Validate delivery rate ranges
    |--------------------------------------------------------------------------
    */

    page.querySelectorAll('.vs-rate-form').forEach(function (form) {

        const minimumOrder = form.querySelector(
            '[name="minimum_order"]'
        );

        const maximumOrder = form.querySelector(
            '[name="maximum_order"]'
        );

        const minimumDays = form.querySelector(
            '[name="delivery_days_min"]'
        );

        const maximumDays = form.querySelector(
            '[name="delivery_days_max"]'
        );

        function validateRanges() {

            maximumOrder.setCustomValidity('');

            minimumDays.setCustomValidity('');

            maximumDays.setCustomValidity('');

            if (
                minimumOrder.value !== '' &&
                maximumOrder.value !== '' &&
                Number(maximumOrder.value) < Number(minimumOrder.value)
            ) {

                maximumOrder.setCustomValidity(
                    'Maximum order value cannot be lower than the minimum.'
                );

            }

            if (
                minimumDays.value !== '' &&
                maximumDays.value === ''
            ) {

                maximumDays.setCustomValidity(
                    'Please enter the maximum delivery days.'
                );

            }

            if (
                maximumDays.value !== '' &&
                minimumDays.value === ''
            ) {

                minimumDays.setCustomValidity(
                    'Please enter the minimum delivery days.'
                );

            }

            if (
                minimumDays.value !== '' &&
                maximumDays.value !== '' &&
                Number(maximumDays.value) < Number(minimumDays.value)
            ) {

                maximumDays.setCustomValidity(
                    'Maximum delivery days cannot be lower than the minimum.'
                );

            }

        }

        [
            minimumOrder,
            maximumOrder,
            minimumDays,
            maximumDays

        ].forEach(function (input) {

            input.addEventListener('input', validateRanges);

        });

        form.addEventListener('submit', function (event) {

            validateRanges();

            if (!form.checkValidity()) {

                event.preventDefault();

                form.reportValidity();

            }

        });

    });

    /*
    |--------------------------------------------------------------------------
    | Confirmation and duplicate submission protection
    |--------------------------------------------------------------------------
    */

    page.querySelectorAll('form').forEach(function (form) {

        form.addEventListener('submit', function (event) {

            if (event.defaultPrevented) {
                return;
            }

            if (!form.checkValidity()) {

                event.preventDefault();

                form.reportValidity();

                return;

            }

            if (form.dataset.submitting === 'true') {

                event.preventDefault();

                return;

            }

            const confirmation = form.dataset.confirm;

            if (
                confirmation &&
                !window.confirm(confirmation)
            ) {

                event.preventDefault();

                return;

            }

            form.dataset.submitting = 'true';

            const submitButton = form.querySelector(
                'button[type="submit"]'
            );

            if (submitButton) {

                submitButton.disabled = true;

                submitButton.setAttribute(
                    'aria-busy',
                    'true'
                );

            }

        });

    });

    /*
    |--------------------------------------------------------------------------
    | Restore controls when returning through browser history
    |--------------------------------------------------------------------------
    */

    window.addEventListener('pageshow', function (event) {

        if (!event.persisted) {
            return;
        }

        page.querySelectorAll('form').forEach(function (form) {

            delete form.dataset.submitting;

            form.querySelectorAll(
                'button[aria-busy="true"]'
            ).forEach(function (button) {

                button.disabled = false;

                button.removeAttribute('aria-busy');

            });

        });

    });

});


/*
|--------------------------------------------------------------------------
| Shipment Status Validation
|--------------------------------------------------------------------------
*/

document.addEventListener('DOMContentLoaded', function () {

    const form = document.querySelector('.vs-status-form');

    if (!form) {
        return;
    }

    const status = form.querySelector(
        '[name="fulfillment_status"]'
    );

    const reason = form.querySelector(
        '[name="reason"]'
    );

    const help = form.querySelector(
        '.vs-reason-help'
    );

    if (!status || !reason) {
        return;
    }

    function validateReason() {

        const failedDelivery =
            status.value === 'delivery_failed';

        reason.required = failedDelivery;

        reason.setCustomValidity('');

        if (
            failedDelivery &&
            reason.value.trim() === ''
        ) {

            reason.setCustomValidity(
                'Please provide a reason for the unsuccessful delivery.'
            );

        }

        if (help) {

            help.textContent = failedDelivery

                ? 'Required: explain why this delivery was unsuccessful.'

                : 'Optional: add information about this delivery update.';

        }

    }

    status.addEventListener('change', validateReason);

    reason.addEventListener('input', validateReason);

    validateReason();

});