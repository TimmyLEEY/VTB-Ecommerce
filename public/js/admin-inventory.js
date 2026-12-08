/* =========================================================
   VTB INVENTORY MANAGEMENT
   Live Stock Adjustment Preview
========================================================= */

(function () {

    'use strict';

    function initializeInventoryAdjustment() {

        const form = document.getElementById(
            'vi-adjustment-form'
        );

        if (!form) {
            return;
        }

        const typeInput = document.getElementById(
            'vi-adjustment-type'
        );

        const quantityInput = document.getElementById(
            'vi-adjustment-quantity'
        );

        const reasonInput = document.getElementById(
            'vi-adjustment-reason'
        );

        const confirmationInput = document.getElementById(
            'vi-adjustment-confirm'
        );

        const submitButton = document.getElementById(
            'vi-adjustment-submit'
        );

        const typeDescription = document.getElementById(
            'vi-type-description'
        );

        const reasonCount = document.getElementById(
            'vi-reason-count'
        );

        const previewChange = document.getElementById(
            'vi-preview-change'
        );

        const previewPhysical = document.getElementById(
            'vi-preview-physical'
        );

        const previewAvailable = document.getElementById(
            'vi-preview-available'
        );

        const warning = document.getElementById(
            'vi-adjustment-warning'
        );


        /* CURRENT INVENTORY BALANCES */

        const stock = Number(form.dataset.stock);

        const reserved = Number(form.dataset.reserved);

        const maximumStock = 4294967295;

        const maximumAdjustment = 1000000;

        let submitting = false;


        /* NUMBER FORMATTER */

        const formatter = new Intl.NumberFormat('en-NG');

        function formatNumber(value) {

            return formatter.format(value);

        }


        /* SUPPORTED ADJUSTMENT TYPES */

        const adjustmentTypes = {

            restock: {

                direction: 1,

                description:
                    'Add newly received merchandise to inventory.'

            },

            adjustment_increase: {

                direction: 1,

                description:
                    'Increase the recorded stock after a physical inventory count.'

            },

            adjustment_decrease: {

                direction: -1,

                description:
                    'Decrease the recorded stock after a physical inventory count.'

            },

            damage: {

                direction: -1,

                description:
                    'Remove damaged or unusable merchandise from inventory.'

            },

            loss: {

                direction: -1,

                description:
                    'Remove missing, lost or stolen merchandise from inventory.'

            }

        };


        /* WARNING MANAGEMENT */

        function showWarning(message) {

            warning.textContent = message;

            warning.hidden = false;

        }

        function clearWarning() {

            warning.textContent = '';

            warning.hidden = true;

        }


        /* PREVIEW COLOURS */

        function setChangeColor(value) {

            previewChange.classList.remove(
                'vi-text-green',
                'vi-text-red'
            );

            if (value > 0) {

                previewChange.classList.add(
                    'vi-text-green'
                );

            } else if (value < 0) {

                previewChange.classList.add(
                    'vi-text-red'
                );

            }

        }


        /* RESET PREVIEW */

        function resetPreview() {

            previewChange.textContent = '0';

            previewPhysical.textContent =
                formatNumber(stock);

            previewAvailable.textContent =
                formatNumber(stock - reserved);

            setChangeColor(0);

            previewAvailable.classList.remove(
                'vi-text-red'
            );

            previewAvailable.classList.add(
                'vi-text-green'
            );

        }


        /* MAIN ADJUSTMENT CALCULATION */

        function updatePreview() {

            clearWarning();

            resetPreview();

            submitButton.disabled = true;

            reasonCount.textContent =
                Array.from(reasonInput.value).length;

            const type = typeInput.value;

            const quantity = Number(quantityInput.value);

            const reason = reasonInput.value.trim();

            const adjustment = Object.hasOwn(
                adjustmentTypes,
                type
            )
                ? adjustmentTypes[type]
                : null;


            /* VALIDATE INITIAL INVENTORY */

            if (

                !Number.isSafeInteger(stock) ||

                !Number.isSafeInteger(reserved) ||

                stock < 0 ||

                reserved < 0 ||

                reserved > stock

            ) {

                showWarning(
                    'The current inventory balance is invalid. Contact the store administrator.'
                );

                return false;

            }


            /* ADJUSTMENT TYPE DESCRIPTION */

            typeDescription.textContent = adjustment

                ? adjustment.description

                : 'Select the reason for changing the physical stock balance.';


            /* REQUIRE VALID ADJUSTMENT TYPE */

            if (!adjustment) {

                return false;

            }


            /* REQUIRE QUANTITY */

            if (quantityInput.value === '') {

                return false;

            }


            /* VALIDATE QUANTITY */

            if (

                !Number.isSafeInteger(quantity) ||

                quantity < 1 ||

                quantity > maximumAdjustment

            ) {

                showWarning(
                    'Enter a whole number between 1 and 1,000,000.'
                );

                return false;

            }


            /* CALCULATE PROJECTED BALANCES */

            const change =
                quantity * adjustment.direction;

            const newPhysical =
                stock + change;

            const newAvailable =
                newPhysical - reserved;


            /* DISPLAY STOCK CHANGE */

            previewChange.textContent =

                (change > 0 ? '+' : '') +

                formatNumber(change);

            setChangeColor(change);


            /* DISPLAY NEW BALANCES */

            previewPhysical.textContent =
                formatNumber(newPhysical);

            previewAvailable.textContent =
                formatNumber(newAvailable);


            /* PROTECT RESERVED INVENTORY */

            if (newPhysical < reserved) {

                previewAvailable.classList.remove(
                    'vi-text-green'
                );

                previewAvailable.classList.add(
                    'vi-text-red'
                );

                showWarning(

                    'This adjustment cannot be completed. ' +

                    'Only ' +

                    formatNumber(stock - reserved) +

                    ' unreserved units can be removed.'

                );

                return false;

            }


            /* PROTECT DATABASE STOCK LIMIT */

            if (newPhysical > maximumStock) {

                showWarning(
                    'The adjustment exceeds the maximum supported inventory balance.'
                );

                return false;

            }


            /* REQUIRE VALID REASON */

            if (

                reason.length === 0 ||

                Array.from(reason).length > 1000

            ) {

                return false;

            }


            /* REQUIRE ADMINISTRATOR CONFIRMATION */

            if (!confirmationInput.checked) {

                return false;

            }


            /* ENABLE SUBMISSION */

            submitButton.disabled = submitting;

            return !submitting;

        }


        /* RESET CONFIRMATION WHEN DETAILS CHANGE */

        function handleAdjustmentChange() {

            confirmationInput.checked = false;

            updatePreview();

        }


        /* EVENT LISTENERS */

        typeInput.addEventListener(

            'change',

            handleAdjustmentChange

        );

        quantityInput.addEventListener(

            'input',

            handleAdjustmentChange

        );

        reasonInput.addEventListener(

            'input',

            handleAdjustmentChange

        );

        confirmationInput.addEventListener(

            'change',

            updatePreview

        );


        /* PREVENT INVALID OR DUPLICATE SUBMISSIONS */

        form.addEventListener('submit', function (event) {

            if (submitting || !updatePreview()) {

                event.preventDefault();

                event.stopImmediatePropagation();

                return;

            }

            submitting = true;

            submitButton.disabled = true;

        }, true);


        /* HANDLE BROWSER BACK NAVIGATION */

        window.addEventListener('pageshow', function () {

            submitting = false;

            confirmationInput.checked = false;

            updatePreview();

        });


        /* INITIALIZE PAGE */

        confirmationInput.checked = false;

        updatePreview();

    }


    if (document.readyState === 'loading') {

        document.addEventListener(

            'DOMContentLoaded',

            initializeInventoryAdjustment

        );

    } else {

        initializeInventoryAdjustment();

    }

})();