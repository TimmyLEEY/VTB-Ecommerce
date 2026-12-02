/* ======================================================
   VTB — ACCOUNT SECURITY INTERACTIONS
====================================================== */

document.addEventListener('DOMContentLoaded', () => {

    const security = document.getElementById('vtb-security');

    if (!security) return;

    const dialogs = security.querySelectorAll('.vtb-sec-dialog');

    const dialogTriggers = new WeakMap();


    /* OPEN DIALOGS */

    security.querySelectorAll('[data-sec-open]').forEach(button => {

        button.addEventListener('click', () => {

            const dialog = document.getElementById(
                button.dataset.secOpen
            );

            if (!(dialog instanceof HTMLDialogElement)) return;

            if (dialog.open) return;

            dialogTriggers.set(dialog, button);

            dialog.showModal();

        });

    });


    /* CLOSE DIALOGS */

    dialogs.forEach(dialog => {

        dialog.querySelectorAll('[data-sec-close]')
            .forEach(button => {

                button.addEventListener('click', () => {

                    dialog.close();

                });

            });


        dialog.addEventListener('click', event => {

            if (event.target !== dialog) return;

            const rect = dialog.getBoundingClientRect();

            const outside =
                event.clientX < rect.left ||
                event.clientX > rect.right ||
                event.clientY < rect.top ||
                event.clientY > rect.bottom;

            if (outside) {

                dialog.close();

            }

        });


        dialog.addEventListener('close', () => {

            dialog.querySelectorAll('input[type="password"], input[data-sec-strength], input[data-sec-confirm-password]')
                .forEach(input => {

                    input.value = '';

                    input.type = 'password';

                    input.setCustomValidity('');

                    input.dispatchEvent(
                        new Event('input')
                    );

                });

            dialog.querySelectorAll('[data-sec-toggle]')
                .forEach(button => {

                    const input = document.getElementById(
                        button.dataset.secToggle
                    );

                    if (input) {

                        input.value = '';

                        input.type = 'password';

                        input.setCustomValidity('');

                    }

                    button.textContent = 'Show';

                    button.setAttribute(
                        'aria-pressed',
                        'false'
                    );

                    button.setAttribute(
                        'aria-label',
                        'Show password'
                    );

                });

            const trigger = dialogTriggers.get(dialog);

            if (trigger) {

                trigger.focus();

            }

        });

    });


    /* PASSWORD VISIBILITY */

    security.querySelectorAll('[data-sec-toggle]')
        .forEach(button => {

            button.addEventListener('click', () => {

                const input = document.getElementById(
                    button.dataset.secToggle
                );

                if (!input) return;

                const visible = input.type === 'password';

                input.type = visible
                    ? 'text'
                    : 'password';

                button.textContent = visible
                    ? 'Hide'
                    : 'Show';

                button.setAttribute(
                    'aria-pressed',
                    String(visible)
                );

                button.setAttribute(
                    'aria-label',
                    visible
                        ? 'Hide password'
                        : 'Show password'
                );

            });

        });


    /* PASSWORD VALIDATION */

    security.querySelectorAll('[data-sec-password-form]')
        .forEach(form => {

            const password = form.querySelector(
                '[data-sec-strength]'
            );

            const confirmation = form.querySelector(
                '[data-sec-confirm-password]'
            );

            const strength = form.querySelector(
                '.vtb-sec-strength'
            );

            const strengthLabel = form.querySelector(
                '[data-sec-strength-label]'
            );

            const matchLabel = form.querySelector(
                '[data-sec-match]'
            );

            if (!password || !confirmation) return;


            function updateStrength() {

                const value = password.value;

                let score = 0;

                const hasLetter = /\p{L}/u.test(value);

                const hasNumber = /[0-9]/.test(value);

                const hasMixedCase =
                    /[a-z]/.test(value) &&
                    /[A-Z]/.test(value);

                const hasSymbol =
                    /[^\p{L}\p{N}\s]/u.test(value);

                if (value.length > 0) score = 1;

                if (
                    value.length >= 12 &&
                    hasLetter &&
                    hasNumber
                ) {

                    score = 2;

                    if (
                        value.length >= 16 ||
                        hasMixedCase
                    ) score = 3;

                    if (
                        value.length >= 16 &&
                        hasSymbol &&
                        hasMixedCase
                    ) score = 4;

                }

                const labels = [

                    'Password strength',

                    'Estimated strength: weak',

                    'Estimated strength: fair',

                    'Estimated strength: good',

                    'Estimated strength: higher',

                ];

                if (strength) {

                    strength.dataset.level = String(score);

                    strength.querySelectorAll('span')
                        .forEach((bar, index) => {

                            bar.classList.toggle(
                                'is-filled',
                                index < score
                            );

                        });

                }

                if (strengthLabel) {

                    strengthLabel.textContent = labels[score];

                }

                password.setCustomValidity('');

                if (value.length > 0) {

                    if (
                        new TextEncoder().encode(value).length > 72
                    ) {

                        password.setCustomValidity(
                            'Your password must not exceed 72 bytes.'
                        );

                    } else if (
                        value.length < 12 ||
                        !hasLetter ||
                        !hasNumber
                    ) {

                        password.setCustomValidity(
                            'Use at least 12 characters, including letters and numbers.'
                        );

                    }

                }

            }


            function updateMatch() {

                const value = confirmation.value;

                const matches = password.value === value;

                confirmation.setCustomValidity('');

                if (matchLabel) {

                    matchLabel.classList.remove(
                        'is-valid',
                        'is-invalid'
                    );

                }

                if (!value) {

                    if (matchLabel) {

                        matchLabel.textContent = '';

                    }

                    return;

                }

                if (matches) {

                    if (matchLabel) {

                        matchLabel.textContent =
                            'Passwords match';

                        matchLabel.classList.add(
                            'is-valid'
                        );

                    }

                } else {

                    confirmation.setCustomValidity(
                        'Your passwords do not match.'
                    );

                    if (matchLabel) {

                        matchLabel.textContent =
                            'Passwords do not match';

                        matchLabel.classList.add(
                            'is-invalid'
                        );

                    }

                }

            }


            password.addEventListener('input', () => {

                updateStrength();

                updateMatch();

            });

            confirmation.addEventListener(
                'input',
                updateMatch
            );


            form.addEventListener('submit', event => {

                updateStrength();

                updateMatch();

                if (!form.checkValidity()) {

                    event.preventDefault();

                    form.reportValidity();

                }

            }, true);


            updateStrength();

            updateMatch();

        });


    /* REMOTE DEVICE CONFIRMATION */

    security.querySelectorAll('form[data-sec-confirm]')
        .forEach(form => {

            form.addEventListener('submit', event => {

                if (event.defaultPrevented) return;

                const confirmed = window.confirm(
                    form.dataset.secConfirm
                );

                if (!confirmed) {

                    event.preventDefault();

                    event.stopImmediatePropagation();

                }

            }, true);

        });


    /* DIALOG SUBMISSION STATE */

    dialogs.forEach(dialog => {

        dialog.querySelectorAll('form')
            .forEach(form => {

                form.addEventListener('submit', event => {

                    if (event.defaultPrevented) return;

                    if (form.dataset.submitting === 'true') {

                        event.preventDefault();

                        return;

                    }

                    form.dataset.submitting = 'true';

                    const submitButton = form.querySelector(
                        'button[type="submit"]'
                    );

                    if (submitButton) {

                        submitButton.dataset.originalText =
                            submitButton.textContent;

                        submitButton.textContent =
                            'Please wait...';

                        submitButton.disabled = true;

                    }

                    dialog.querySelectorAll('[data-sec-close]')
                        .forEach(button => {

                            button.disabled = true;

                        });

                });

            });

        dialog.addEventListener('cancel', event => {

            if (
                dialog.querySelector(
                    'form[data-submitting="true"]'
                )
            ) {

                event.preventDefault();

            }

        });

    });


    /* REOPEN AFTER SERVER VALIDATION ERROR */

    dialogs.forEach(dialog => {

        if (
            dialog.dataset.reopen === 'true' &&
            !dialog.open
        ) {

            dialog.showModal();

        }

    });


    /* BROWSER BACK / FORWARD CACHE */

    window.addEventListener('pageshow', event => {

        if (event.persisted) {

            window.location.reload();

        }

    });

});