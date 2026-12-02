import './addresses';
import './security';
/* =========================================================
   VTB — CUSTOMER DASHBOARD INTERACTIONS
========================================================= */

document.addEventListener('DOMContentLoaded', () => {

    const page = document.querySelector('.vtb-account-page');

    if (!page) return;

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    );

    const desktopPointer = window.matchMedia(
        '(hover: hover) and (pointer: fine)'
    );

    const mobileViewport = window.matchMedia(
        '(max-width: 800px)'
    );


    /* =====================================================
       MOBILE ACCOUNT NAVIGATION
    ===================================================== */

    const sidebar = document.getElementById(
        'vtb-account-sidebar'
    );

    const mobileToggle = document.getElementById(
        'vtb-account-mobile-toggle'
    );

    function setMenuOpen(open) {

        if (!sidebar || !mobileToggle) return;

        sidebar.classList.toggle('is-open', open);

        mobileToggle.setAttribute(
            'aria-expanded',
            String(open)
        );

        sidebar.inert = mobileViewport.matches && !open;
    }

    if (sidebar && mobileToggle) {

        page.classList.add('is-account-enhanced');

        setMenuOpen(false);

        mobileToggle.addEventListener('click', () => {

            const isOpen =
                mobileToggle.getAttribute('aria-expanded')
                === 'true';

            setMenuOpen(!isOpen);
        });

        document.addEventListener('keydown', (event) => {

            if (
                event.key === 'Escape' &&
                mobileViewport.matches &&
                sidebar.classList.contains('is-open')
            ) {

                setMenuOpen(false);

                mobileToggle.focus();
            }
        });

        mobileViewport.addEventListener('change', () => {

            setMenuOpen(false);
        });
    }


    /* =====================================================
       CINEMATIC WELCOME BANNER PARALLAX
    ===================================================== */

    const banner = document.querySelector(
        '[data-account-parallax]'
    );

    let animationFrame = null;

    function resetParallax() {

        if (animationFrame !== null) {

            cancelAnimationFrame(animationFrame);

            animationFrame = null;
        }

        if (!banner) return;

        banner.style.setProperty(
            '--account-parallax-x',
            '0px'
        );

        banner.style.setProperty(
            '--account-parallax-y',
            '0px'
        );
    }

    if (banner) {

        banner.addEventListener('pointermove', (event) => {

            if (
                reducedMotion.matches ||
                !desktopPointer.matches ||
                mobileViewport.matches ||
                event.pointerType !== 'mouse'
            ) {
                return;
            }

            const rect = banner.getBoundingClientRect();

            if (!rect.width || !rect.height) return;

            const x =
                (event.clientX - rect.left) / rect.width - 0.5;

            const y =
                (event.clientY - rect.top) / rect.height - 0.5;

            if (animationFrame !== null) {

                cancelAnimationFrame(animationFrame);
            }

            animationFrame = requestAnimationFrame(() => {

                banner.style.setProperty(
                    '--account-parallax-x',
                    `${x * 26}px`
                );

                banner.style.setProperty(
                    '--account-parallax-y',
                    `${y * 18}px`
                );

                animationFrame = null;
            });

        }, { passive: true });

        banner.addEventListener(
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

        mobileViewport.addEventListener(
            'change',
            resetParallax
        );
    }


    /* =====================================================
       BRANDED LOADING OVERLAY
    ===================================================== */

    const loader = document.getElementById(
        'vtb-account-loader'
    );

    const loaderMessage = document.getElementById(
        'vtb-account-loader-message'
    );

    const container = document.querySelector(
        '.vtb-account-container'
    );

    let isLoading = false;

    const disabledButtons = new Set();

    function showLoader(message = 'Please wait...') {

        if (isLoading) return false;

        isLoading = true;

        if (loaderMessage) {

            loaderMessage.textContent = message;
        }

        if (loader) {

            loader.hidden = false;
        }

        if (container) {

            container.setAttribute('aria-busy', 'true');
        }

        return true;
    }

    function hideLoader() {

        isLoading = false;

        if (loader) {

            loader.hidden = true;
        }

        if (container) {

            container.removeAttribute('aria-busy');
        }

        disabledButtons.forEach((button) => {

            button.disabled = false;
        });

        disabledButtons.clear();
    }


    /* =====================================================
       FORM SUBMISSION PROTECTION
    ===================================================== */

    document.querySelectorAll(
        '[data-account-form]'
    ).forEach((form) => {

        form.addEventListener('submit', (event) => {

            if (event.defaultPrevented) return;

            if (isLoading) {

                event.preventDefault();

                return;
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

            form.querySelectorAll(
                'button[type="submit"]:not([name])'
            ).forEach((button) => {

                if (!button.disabled) {

                    disabledButtons.add(button);

                    button.disabled = true;
                }
            });

        });
    });


    /* =====================================================
       RESTORE UI AFTER BROWSER BACK NAVIGATION
    ===================================================== */

    window.addEventListener('pageshow', () => {

        hideLoader();

        resetParallax();

        setMenuOpen(false);
    });

});