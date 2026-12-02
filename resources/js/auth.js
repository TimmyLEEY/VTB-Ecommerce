/* =========================================================
   VTB — AUTHENTICATION EXPERIENCE
========================================================= */

document.addEventListener('DOMContentLoaded', () => {

    const page = document.querySelector('.vtb-auth-page');

    if (!page) return;

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    );

    const desktopPointer = window.matchMedia(
        '(hover: hover) and (pointer: fine)'
    );


    /* =====================================================
       1. CINEMATIC MOUSE PARALLAX
    ===================================================== */

    const editorial = document.querySelector(
        '.vtb-auth-editorial'
    );

    let parallaxFrame = null;

    function resetParallax() {

        if (parallaxFrame !== null) {
            cancelAnimationFrame(parallaxFrame);
            parallaxFrame = null;
        }

        if (!editorial) return;

        editorial.style.setProperty(
            '--parallax-x',
            '0px'
        );

        editorial.style.setProperty(
            '--parallax-y',
            '0px'
        );
    }

    if (editorial) {

        editorial.addEventListener('pointermove', (event) => {

            if (
                reducedMotion.matches ||
                !desktopPointer.matches ||
                event.pointerType !== 'mouse'
            ) {
                return;
            }

            const rect = editorial.getBoundingClientRect();

            if (!rect.width || !rect.height) return;

            const x = (
                (event.clientX - rect.left) / rect.width
            ) - 0.5;

            const y = (
                (event.clientY - rect.top) / rect.height
            ) - 0.5;

            if (parallaxFrame !== null) {
                cancelAnimationFrame(parallaxFrame);
            }

            parallaxFrame = requestAnimationFrame(() => {

                editorial.style.setProperty(
                    '--parallax-x',
                    `${x * 28}px`
                );

                editorial.style.setProperty(
                    '--parallax-y',
                    `${y * 28}px`
                );

                parallaxFrame = null;
            });

        }, { passive: true });

        editorial.addEventListener(
            'pointerleave',
            resetParallax
        );

        reducedMotion.addEventListener(
            'change',
            resetParallax
        );

        desktopPointer.addEventListener(
            'change',
            resetParallax
        );
    }


    /* =====================================================
       2. SHOW AND HIDE PASSWORD
    ===================================================== */

    const passwordToggles = document.querySelectorAll(
        '[data-password-toggle]'
    );

    passwordToggles.forEach((button) => {

        const inputId = button.dataset.passwordToggle;

        const input = document.getElementById(inputId);

        if (!input) return;

        const originalContent = button.innerHTML;

        button.addEventListener('click', () => {

            const isHidden = input.type === 'password';

            input.type = isHidden
                ? 'text'
                : 'password';

            button.setAttribute(
                'aria-pressed',
                String(isHidden)
            );

            button.setAttribute(
                'aria-label',
                isHidden
                    ? 'Hide password'
                    : 'Show password'
            );

            if (isHidden) {

                button.textContent = 'Hide';

            } else {

                button.innerHTML = originalContent;
            }
        });
    });


    /* =====================================================
       3. PASSWORD STRENGTH INDICATOR
       Advisory only — backend validation remains authoritative
    ===================================================== */

    const strengthInput = document.querySelector(
        '[data-password-strength]'
    );

    const strengthContainer = document.getElementById(
        'vtb-password-strength'
    );

    const strengthLabel = document.getElementById(
        'vtb-password-strength-label'
    );

    const strengthBars = strengthContainer
        ? strengthContainer.querySelectorAll(
            '.vtb-auth-strength-bars span'
        )
        : [];

    function calculateStrength(password) {

        if (!password.length) return 0;

        let score = 0;

        if (password.length >= 8) score++;

        if (password.length >= 12) score++;

        if (
            /\p{L}/u.test(password) &&
            /[0-9]/.test(password)
        ) {
            score++;
        }

        if (
            /[A-Z]/.test(password) &&
            /[a-z]/.test(password) &&
            /[^A-Za-z0-9\s]/.test(password)
        ) {
            score++;
        }

        if (password.length < 8) {
            return 1;
        }

        return Math.max(1, Math.min(score, 4));
    }

    function updatePasswordStrength() {

        if (
            !strengthInput ||
            !strengthContainer ||
            !strengthLabel
        ) {
            return;
        }

        const password = strengthInput.value;

        if (!password) {

            strengthContainer.hidden = true;

            return;
        }

        const strength = calculateStrength(password);

        const labels = [
            '',
            'Basic password',
            'Fair password',
            'Good password',
            'Higher estimated strength'
        ];

        strengthContainer.hidden = false;

        strengthContainer.dataset.level = String(strength);

        strengthBars.forEach((bar, index) => {

            bar.classList.toggle(
                'is-filled',
                index < strength
            );
        });

        strengthLabel.textContent = labels[strength];
    }

    if (strengthInput) {

        strengthInput.addEventListener(
            'input',
            updatePasswordStrength
        );

        updatePasswordStrength();
    }


    /* =====================================================
       4. PASSWORD REQUIREMENTS
    ===================================================== */

    function validatePasswordRequirements() {

        if (!strengthInput) return;

        const password = strengthInput.value;

        strengthInput.setCustomValidity('');

        if (!password) return;

        const byteLength = new TextEncoder()
            .encode(password).length;

        if (byteLength > 72) {

            strengthInput.setCustomValidity(
                'Your password exceeds the allowed length.'
            );

            return;
        }

        if (
            password.length < 8 ||
            !/\p{L}/u.test(password) ||
            !/[0-9]/.test(password)
        ) {

            strengthInput.setCustomValidity(
                'Use at least 8 characters, including letters and numbers.'
            );
        }
    }

    if (strengthInput) {

        strengthInput.addEventListener(
            'input',
            validatePasswordRequirements
        );
    }


    /* =====================================================
       5. PASSWORD CONFIRMATION
    ===================================================== */

    const passwordInput = document.getElementById(
        'password'
    );

    const confirmationInput = document.getElementById(
        'password_confirmation'
    );

    const matchLabel = document.getElementById(
        'vtb-password-match'
    );

    function validatePasswordMatch() {

        if (!passwordInput || !confirmationInput) return;

        const password = passwordInput.value;

        const confirmation = confirmationInput.value;

        confirmationInput.setCustomValidity('');

        if (matchLabel) {

            matchLabel.classList.remove(
                'is-match',
                'is-mismatch'
            );

            matchLabel.textContent = '';
        }

        if (!confirmation) return;

        if (password === confirmation) {

            if (matchLabel) {

                matchLabel.textContent =
                    'Passwords match.';

                matchLabel.classList.add('is-match');
            }

        } else {

            confirmationInput.setCustomValidity(
                'Your passwords do not match.'
            );

            if (matchLabel) {

                matchLabel.textContent =
                    'Passwords do not match.';

                matchLabel.classList.add('is-mismatch');
            }
        }
    }

    if (passwordInput && confirmationInput) {

        passwordInput.addEventListener(
            'input',
            validatePasswordMatch
        );

        confirmationInput.addEventListener(
            'input',
            validatePasswordMatch
        );
    }


    /* =====================================================
       6. BRANDED LOADING OVERLAY
    ===================================================== */

    const loader = document.getElementById(
        'vtb-auth-loader'
    );

    const loaderMessage = document.getElementById(
        'vtb-auth-loader-message'
    );

    const authShell = document.querySelector(
        '.vtb-auth-shell'
    );

    let isLoading = false;

    const disabledButtons = new Set();

    function showLoader(message = 'Please wait...') {

        if (isLoading) return false;

        isLoading = true;

        page.classList.add('is-auth-loading');

        if (loaderMessage) {

            loaderMessage.textContent = message;
        }

        if (loader) {

            loader.hidden = false;
        }

        if (authShell) {

            authShell.setAttribute(
                'aria-busy',
                'true'
            );
        }

        return true;
    }

    function hideLoader() {

        isLoading = false;

        page.classList.remove('is-auth-loading');

        if (loader) {

            loader.hidden = true;
        }

        if (authShell) {

            authShell.removeAttribute('aria-busy');
        }

        disabledButtons.forEach((button) => {

            button.disabled = false;
        });

        disabledButtons.clear();
    }


    /* =====================================================
       7. PREVENT ACCIDENTAL DUPLICATE SUBMISSIONS
    ===================================================== */

    const authForms = document.querySelectorAll(
        '[data-auth-form]'
    );

    authForms.forEach((form) => {

        form.addEventListener('submit', (event) => {

            if (event.defaultPrevented) return;

            if (isLoading) {

                event.preventDefault();

                return;
            }

            if (form.contains(strengthInput)) {

                validatePasswordRequirements();
            }

            if (form.contains(confirmationInput)) {

                validatePasswordMatch();
            }

            if (!form.checkValidity()) {

                event.preventDefault();

                form.reportValidity();

                return;
            }

            const message =
                form.dataset.loadingMessage ||
                'Please wait...';

            if (!showLoader(message)) {

                event.preventDefault();

                return;
            }

            /*
             * Disable only unnamed submit buttons.
             * Named controls may carry required form values.
             */

            form.querySelectorAll(
                'button[type="submit"]:not([name])'
            ).forEach((button) => {

                if (!button.disabled) {

                    disabledButtons.add(button);

                    button.disabled = true;
                }
            });

            /*
             * Keep native Laravel form submission.
             * No passwords are stored in localStorage.
             * No authentication request is automatically retried.
             */
        });
    });


    /* =====================================================
       8. GOOGLE AUTHENTICATION NAVIGATION
    ===================================================== */

    const navigationLinks = document.querySelectorAll(
        '[data-auth-navigation]'
    );

    navigationLinks.forEach((link) => {

        link.addEventListener('click', (event) => {

            if (
                event.defaultPrevented ||
                event.button !== 0 ||
                event.ctrlKey ||
                event.metaKey ||
                event.shiftKey ||
                event.altKey ||
                link.target === '_blank'
            ) {
                return;
            }

            if (isLoading) {

                event.preventDefault();

                return;
            }

            showLoader(
                link.dataset.loadingMessage ||
                'Connecting...'
            );
        });
    });


    /* =====================================================
       9. BROWSER BACK BUTTON RECOVERY
    ===================================================== */

    window.addEventListener('pageshow', () => {

        hideLoader();

        resetParallax();

        updatePasswordStrength();

        validatePasswordRequirements();

        validatePasswordMatch();
    });


    /* =====================================================
       10. VALIDATION ERROR ACCESSIBILITY
    ===================================================== */

    const invalidInput = document.querySelector(
        '[aria-invalid="true"]'
    );

    if (invalidInput) {

        invalidInput.focus({
            preventScroll: true
        });
    }

});