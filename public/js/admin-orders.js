"use strict";

document.addEventListener("DOMContentLoaded", function () {

    const filterForm = document.getElementById(
        "vo-filter-form"
    );

    const dateFrom = document.getElementById(
        "vo-date-from"
    );

    const dateTo = document.getElementById(
        "vo-date-to"
    );

    /*
    |--------------------------------------------------------------------------
    | Date Range Validation
    |--------------------------------------------------------------------------
    */

    function validateDateRange() {

        if (!dateFrom || !dateTo) {
            return;
        }

        dateTo.min = dateFrom.value || "";

        dateTo.setCustomValidity("");

        if (
            dateFrom.value &&
            dateTo.value &&
            dateTo.value < dateFrom.value
        ) {

            dateTo.setCustomValidity(
                "The ending date cannot be before the starting date."
            );

        }

    }

    if (dateFrom && dateTo) {

        dateFrom.addEventListener(
            "change",
            validateDateRange
        );

        dateTo.addEventListener(
            "change",
            validateDateRange
        );

        validateDateRange();

    }

    if (filterForm) {

        filterForm.addEventListener(
            "submit",
            function (event) {

                validateDateRange();

                if (!filterForm.checkValidity()) {

                    event.preventDefault();

                    filterForm.reportValidity();

                }

            }
        );

    }

});



document.addEventListener("DOMContentLoaded", function () {

    const form = document.getElementById(
        "vo-fulfillment-form"
    );

    const status = document.getElementById(
        "vo-next-status"
    );

    const reason = document.getElementById(
        "vo-reason"
    );

    if (!form || !status || !reason) {
        return;
    }

    function validateFulfillment() {

        const deliveryFailed =
            status.value === "delivery_failed";

        reason.required = deliveryFailed;

        reason.setCustomValidity("");

        if (
            deliveryFailed &&
            reason.value.trim() === ""
        ) {

            reason.setCustomValidity(
                "Please provide a reason for the unsuccessful delivery."
            );

        }

    }

    status.addEventListener(
        "change",
        validateFulfillment
    );

    reason.addEventListener(
        "input",
        validateFulfillment
    );

    form.addEventListener("submit", function (event) {

        validateFulfillment();

        if (!form.checkValidity()) {

            event.preventDefault();

            form.reportValidity();

        }

    });

    validateFulfillment();

});


/* =====================================================
   ORDER CANCELLATION CONFIRMATION
   ===================================================== */

document.addEventListener("DOMContentLoaded", function () {

    const form = document.getElementById(
        "vo-cancellation-form"
    );

    if (!form) {
        return;
    }

    const reason = document.getElementById(
        "cancellation_reason"
    );

    const confirmation = document.getElementById(
        "confirm_cancellation"
    );

    const counter = document.getElementById(
        "vo-cancellation-count"
    );

    const button = document.getElementById(
        "vo-cancel-order-button"
    );

    if (!reason || !confirmation || !counter || !button) {
        return;
    }

    let submitting = false;

    function updateCancellationState() {

        const length = reason.value.length;

        counter.textContent =
            `${length}/500 characters`;

        button.disabled =

            submitting ||

            reason.value.trim().length === 0 ||

            length > 500 ||

            !confirmation.checked;
    }

    reason.addEventListener(
        "input",
        updateCancellationState
    );

    confirmation.addEventListener(
        "change",
        updateCancellationState
    );

    form.addEventListener("submit", function (event) {

        if (
            submitting ||
            !reason.value.trim() ||
            reason.value.length > 500 ||
            !confirmation.checked
        ) {

            event.preventDefault();

            return;
        }

        const approved = window.confirm(

            "Are you sure you want to cancel this order? " +

            "Reserved inventory will be released. " +

            "This action cannot be undone."

        );

        if (!approved) {

            event.preventDefault();

            return;
        }

        submitting = true;

        button.disabled = true;

        button.textContent = "Cancelling order...";

    });

    updateCancellationState();

});