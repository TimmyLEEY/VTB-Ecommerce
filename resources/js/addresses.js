document.addEventListener('DOMContentLoaded', () => {

    const module = document.getElementById(
        'vtb-address-module'
    );

    if (!module) return;


    /* ==========================================
       DOM ELEMENTS
    ========================================== */

    const get = id => document.getElementById(id);

    const dialog = get('vtb-address-dialog');

    const form = get('vtb-address-form');

    const title = get('vtb-address-dialog-title');

    const method = get('vtb-address-method');

    const editId = get('vtb-address-edit-id');

    const country = get('address-country_code');

    const state = get('address-state');

    const defaultCheckbox = get(
        'vtb-address-default-checkbox'
    );

    const deleteDialog = get(
        'vtb-address-delete-dialog'
    );

    const deleteForm = get(
        'vtb-address-delete-form'
    );

    const deleteLabel = get(
        'vtb-address-delete-label'
    );


    if (
        !dialog ||
        !form ||
        !deleteDialog ||
        !deleteForm
    ) return;


    /* ==========================================
       CONFIGURATION
    ========================================== */

    const fields = [
        'label',
        'recipient_name',
        'phone',
        'country_code',
        'state',
        'city',
        'address_line_1',
        'address_line_2',
        'postal_code',
        'landmark'
    ];

    const requiredStateCountries = [
        'NG',
        'US',
        'CA',
        'AU'
    ];

    let submitting = false;

    let activeTrigger = null;

    let deleteUrl = null;

    const disabledButtons = new Map();


    /* ==========================================
       VALIDATE FORM DESTINATION
    ========================================== */

    function safeUrl(value) {

        if (!value) return null;

        try {

            const url = new URL(
                value,
                window.location.origin
            );

            if (
                url.origin !== window.location.origin ||
                !['http:', 'https:'].includes(url.protocol)
            ) {

                return null;

            }

            return url.href;

        } catch {

            return null;

        }

    }


    /* ==========================================
       COUNTRY VALIDATION
    ========================================== */

    function updateCountryRequirements() {

        if (!country || !state) return;

        state.required =
            requiredStateCountries.includes(
                country.value
            );

        const stateLabel = module.querySelector(
            'label[for="address-state"]'
        );

        if (stateLabel) {

            stateLabel.textContent = state.required
                ? 'State / Region *'
                : 'State / Region';

        }

    }

    country?.addEventListener(
        'change',
        updateCountryRequirements
    );


    /* ==========================================
       CLEAR VALIDATION MESSAGES
    ========================================== */

    function clearValidationErrors() {

        form.querySelectorAll('[aria-invalid]')
            .forEach(input => {

                input.removeAttribute('aria-invalid');

            });

        form.querySelectorAll('[data-address-errors]')
            .forEach(error => {

                error.hidden = true;

            });

    }


    /* ==========================================
       DIALOG MANAGEMENT
    ========================================== */

    function openDialog(target, trigger = null) {

        if (
            submitting ||
            typeof target.showModal !== 'function'
        ) return;

        activeTrigger = trigger;

        if (!target.open) {

            target.showModal();

        }

        document.body.classList.add(
            'vtb-address-dialog-open'
        );

    }


    function closeDialog(target) {

        if (submitting) return;

        if (target.open) {

            target.close();

        }

    }


    function handleDialogClosed() {

        if (!dialog.open && !deleteDialog.open) {

            document.body.classList.remove(
                'vtb-address-dialog-open'
            );

        }

        if (!submitting) {

            activeTrigger?.focus();

            activeTrigger = null;

        }

    }


    dialog.addEventListener(
        'close',
        handleDialogClosed
    );

    deleteDialog.addEventListener(
        'close',
        handleDialogClosed
    );


    [dialog, deleteDialog].forEach(target => {

        target.addEventListener('cancel', event => {

            if (submitting) {

                event.preventDefault();

            }

        });

    });


    /* ==========================================
       RESET ADDRESS FORM
    ========================================== */

    function resetAddressForm() {

        clearValidationErrors();

        fields.forEach(name => {

            const input = form.elements.namedItem(name);

            if (!input) return;

            input.value = '';

        });

        if (country) {

            country.value =
                module.dataset.defaultCountry || 'NG';

        }

        if (defaultCheckbox) {

            defaultCheckbox.checked =
                module.querySelectorAll(
                    '.vtb-address-card'
                ).length === 0;

        }

        if (editId) {

            editId.value = '';

        }

        if (method) {

            method.disabled = true;

        }

        updateCountryRequirements();

    }


    /* ==========================================
       ADD ADDRESS
    ========================================== */

    module.querySelectorAll('[data-address-add]')
        .forEach(button => {

            button.addEventListener('click', () => {

                if (submitting) return;

                const url = safeUrl(
                    module.dataset.storeUrl
                );

                if (!url) return;

                resetAddressForm();

                form.action = url;

                title.textContent = 'Add an address.';

                openDialog(dialog, button);

            });

        });


    /* ==========================================
       EDIT ADDRESS
    ========================================== */

    module.querySelectorAll('[data-address-edit]')
        .forEach(button => {

            button.addEventListener('click', () => {

                if (submitting) return;

                const url = safeUrl(
                    button.dataset.updateUrl
                );

                if (!url) return;

                let address;

                try {

                    address = JSON.parse(
                        button.dataset.address
                    );

                } catch {

                    return;

                }

                if (
                    !address ||
                    typeof address !== 'object'
                ) return;

                resetAddressForm();

                fields.forEach(name => {

                    const input =
                        form.elements.namedItem(name);

                    if (!input) return;

                    const value = address[name];

                    input.value =
                        typeof value === 'string' ||
                        typeof value === 'number'
                            ? String(value)
                            : '';

                });

                if (defaultCheckbox) {

                    defaultCheckbox.checked =
                        address.is_default === true ||
                        address.is_default === 1;

                }

                form.action = url;

                method.disabled = false;

                method.value = 'PATCH';

                editId.value =
                    button.dataset.addressId || '';

                title.textContent = 'Edit address.';

                updateCountryRequirements();

                openDialog(dialog, button);

            });

        });


    /* ==========================================
       CLOSE ADDRESS FORM
    ========================================== */

    module.querySelectorAll('[data-address-close]')
        .forEach(button => {

            button.addEventListener('click', () => {

                closeDialog(dialog);

            });

        });


    /* ==========================================
       DELETE CONFIRMATION
    ========================================== */

    module.querySelectorAll('[data-address-delete]')
        .forEach(button => {

            button.addEventListener('click', () => {

                if (submitting) return;

                deleteUrl = safeUrl(
                    button.dataset.deleteUrl
                );

                if (!deleteUrl) return;

                deleteForm.action = deleteUrl;

                deleteLabel.textContent =
                    button.dataset.addressLabel ||
                    'this address';

                openDialog(deleteDialog, button);

            });

        });


    module.querySelectorAll('[data-delete-cancel]')
        .forEach(button => {

            button.addEventListener('click', () => {

                closeDialog(deleteDialog);

            });

        });


    /* ==========================================
       CLOSE WHEN CLICKING OUTSIDE
    ========================================== */

    [dialog, deleteDialog].forEach(target => {

        target.addEventListener('click', event => {

            if (
                event.target !== target ||
                submitting
            ) return;

            const rect =
                target.getBoundingClientRect();

            const outside =

                event.clientX < rect.left ||

                event.clientX > rect.right ||

                event.clientY < rect.top ||

                event.clientY > rect.bottom;

            if (outside) {

                closeDialog(target);

            }

        });

    });


    /* ==========================================
       PREVENT DUPLICATE FORM SUBMISSIONS
    ========================================== */

    function startSubmitting(targetForm, targetDialog) {

        submitting = true;

        targetDialog.classList.add('is-submitting');

        targetForm.setAttribute('aria-busy', 'true');

        targetDialog.querySelectorAll('button')
            .forEach(button => {

                disabledButtons.set(
                    button,
                    button.disabled
                );

                button.disabled = true;

            });

        const submitButton = targetForm.querySelector(
            'button[type="submit"]'
        );

        if (submitButton) {

            submitButton.dataset.originalText =
                submitButton.textContent.trim();

            submitButton.textContent =
                targetForm === deleteForm
                    ? 'Removing address...'
                    : 'Saving address...';

        }

    }


    form.addEventListener('submit', event => {

        if (
            submitting ||
            !safeUrl(form.action)
        ) {

            event.preventDefault();

            return;

        }

        if (event.defaultPrevented) return;

        startSubmitting(form, dialog);

    });


    deleteForm.addEventListener('submit', event => {

        if (
            submitting ||
            !deleteUrl ||
            safeUrl(deleteForm.action) !== deleteUrl
        ) {

            event.preventDefault();

            return;

        }

        if (event.defaultPrevented) return;

        startSubmitting(
            deleteForm,
            deleteDialog
        );

    });


    /* ==========================================
       RESET SUBMISSION STATE
    ========================================== */

    function resetSubmitting() {

        submitting = false;

        disabledButtons.forEach((disabled, button) => {

            button.disabled = disabled;

        });

        disabledButtons.clear();

        [form, deleteForm].forEach(targetForm => {

            targetForm.removeAttribute('aria-busy');

            const button = targetForm.querySelector(
                'button[type="submit"]'
            );

            if (button?.dataset.originalText) {

                button.textContent =
                    button.dataset.originalText;

                delete button.dataset.originalText;

            }

        });

        dialog.classList.remove('is-submitting');

        deleteDialog.classList.remove('is-submitting');

    }


    /* ==========================================
       BROWSER BACK NAVIGATION
    ========================================== */

    window.addEventListener('pageshow', event => {

        if (!event.persisted) return;

        resetSubmitting();

        if (dialog.open) {

            dialog.close();

        }

        if (deleteDialog.open) {

            deleteDialog.close();

        }

        document.body.classList.remove(
            'vtb-address-dialog-open'
        );

        window.location.reload();

    });


    /* ==========================================
       REOPEN FORM AFTER VALIDATION FAILURE
    ========================================== */

    updateCountryRequirements();

    if (module.dataset.reopen === 'true') {

        openDialog(dialog);

        const invalidField = form.querySelector(
            '[aria-invalid="true"]'
        );

        invalidField?.focus();

    }

});