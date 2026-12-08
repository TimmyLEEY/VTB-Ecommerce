document.addEventListener('DOMContentLoaded', () => {

    /*
    |--------------------------------------------------------------------------
    | LUCIDE ICONS
    |--------------------------------------------------------------------------
    */

    if (window.lucide) {
        window.lucide.createIcons();
    }

    const body = document.body;

    /*
    |--------------------------------------------------------------------------
    | GLOBAL LOADER
    |--------------------------------------------------------------------------
    */

    const loader = document.getElementById(
        'va-global-loader'
    );

    const loaderMessage = document.getElementById(
        'va-loader-message'
    );

    let isLoading = false;

    let previousFocus = null;

    let navigationPending = false;

    function showLoader(message = 'Please wait...') {

        if (!loader || !loaderMessage) {
            return;
        }

        loaderMessage.textContent = message;

        if (isLoading) {
            return;
        }

        previousFocus = document.activeElement;

        isLoading = true;

        body.classList.add('va-loading');

        if (!loader.open) {

            loader.showModal();

        }

    }

    function hideLoader() {

        isLoading = false;

        navigationPending = false;

        body.classList.remove('va-loading');

        if (loader && loader.open) {

            loader.close();

        }

        if (
            previousFocus &&
            previousFocus.isConnected &&
            typeof previousFocus.focus === 'function'
        ) {

            previousFocus.focus({
                preventScroll: true
            });

        }

        previousFocus = null;

    }

    /*
    |--------------------------------------------------------------------------
    | REUSABLE LOADER API
    |--------------------------------------------------------------------------
    */

    window.VTBLoader = {

        show: showLoader,

        hide: hideLoader,

        isLoading: () => isLoading,

        async run(callback, message = 'Processing...') {

            if (isLoading || navigationPending) {
                throw new Error(
                    'Another operation is already in progress.'
                );
            }

            showLoader(message);

            try {

                return await callback();

            } finally {

                hideLoader();

            }

        }

    };

    /*
    |--------------------------------------------------------------------------
    | PREVENT ACCIDENTAL LOADER DISMISSAL
    |--------------------------------------------------------------------------
    */

    if (loader) {

        loader.addEventListener('cancel', (event) => {

            event.preventDefault();

        });

    }

    /*
    |--------------------------------------------------------------------------
    | INTERNAL PAGE NAVIGATION
    |--------------------------------------------------------------------------
    */

    window.addEventListener('click', (event) => {

        if (event.defaultPrevented) {
            return;
        }

        if (
            event.button !== 0 ||
            event.ctrlKey ||
            event.metaKey ||
            event.shiftKey ||
            event.altKey
        ) {
            return;
        }

        if (!(event.target instanceof Element)) {
            return;
        }

        const link = event.target.closest('a[href]');

        if (!link) {
            return;
        }

        if (
            link.closest('[data-no-loader]') ||
            link.hasAttribute('download') ||
            link.getAttribute('aria-disabled') === 'true'
        ) {
            return;
        }

        const target = link.getAttribute('target');

        if (target && target.toLowerCase() !== '_self') {
            return;
        }

        const href = link.getAttribute('href');

        if (
            !href ||
            href.startsWith('#') ||
            href.startsWith('javascript:') ||
            href.startsWith('mailto:') ||
            href.startsWith('tel:')
        ) {
            return;
        }

        let destination;

        try {

            destination = new URL(
                link.href,
                window.location.href
            );

        } catch {

            return;

        }

        if (
            destination.origin !== window.location.origin ||
            !['http:', 'https:'].includes(destination.protocol)
        ) {
            return;
        }

        if (
            destination.pathname === window.location.pathname &&
            destination.search === window.location.search &&
            destination.hash
        ) {
            return;
        }

        if (navigationPending || isLoading) {

            event.preventDefault();

            return;

        }

        const message = link.dataset.loaderMessage
            || 'Loading workspace...';

        queueMicrotask(() => {

            if (event.defaultPrevented) {
                return;
            }

            navigationPending = true;

            showLoader(message);

        });

    });

    /*
    |--------------------------------------------------------------------------
    | FORM SUBMISSIONS
    |--------------------------------------------------------------------------
    */

    window.addEventListener('submit', (event) => {

        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        if (event.defaultPrevented) {
            return;
        }

        if (
            form.closest('[data-no-loader]') ||
            event.submitter?.closest('[data-no-loader]')
        ) {
            return;
        }

        const target = event.submitter?.getAttribute('formtarget')
            || form.getAttribute('target');

        if (target && target.toLowerCase() !== '_self') {
            return;
        }

        const method = (
            event.submitter?.getAttribute('formmethod')
            || form.method
            || 'GET'
        ).toUpperCase();

        if (method === 'DIALOG') {
            return;
        }

        const action = event.submitter?.getAttribute('formaction')
            || form.action;

        try {

            if (
                new URL(action, window.location.href).origin
                !== window.location.origin
            ) {
                return;
            }

        } catch {

            return;

        }

        if (isLoading || navigationPending) {

            event.preventDefault();

            return;

        }

        let message = event.submitter?.dataset.loaderMessage
            || form.dataset.loaderMessage;

        if (!message) {

            const fileInputs = form.querySelectorAll(
                'input[type="file"]'
            );

            const hasFiles = Array.from(fileInputs).some(
                input => input.files && input.files.length > 0
            );

            if (hasFiles) {

                message = 'Uploading and processing images...';

            } else if (method === 'GET') {

                message = 'Loading results...';

            } else if (
                new URL(action, window.location.href)
                    .pathname.endsWith('/logout')
            ) {

                message = 'Signing out securely...';

            } else if (
                new URL(action, window.location.href)
                    .pathname.endsWith('/login')
            ) {

                message = 'Signing in securely...';

            } else {

                message = 'Saving your changes...';

            }

        }

        queueMicrotask(() => {

            if (event.defaultPrevented) {
                return;
            }

            navigationPending = true;

            showLoader(message);

        });

    });

    /*
    |--------------------------------------------------------------------------
    | RESET LOADER ON PAGE RESTORATION
    |--------------------------------------------------------------------------
    */

    window.addEventListener('pageshow', () => {

        hideLoader();

    });

    /*
    |--------------------------------------------------------------------------
    | RESPONSIVE SIDEBAR
    |--------------------------------------------------------------------------
    */

    const menuButton = document.getElementById(
        'va-menu-button'
    );

    const overlay = document.getElementById(
        'va-overlay'
    );

    const sidebar = document.getElementById(
        'va-sidebar'
    );

    const mobile = window.matchMedia(
        '(max-width: 1024px)'
    );

    if (!menuButton || !overlay || !sidebar) {
        return;
    }

    function updateNavigation() {

        const expanded = mobile.matches

            ? body.classList.contains('va-mobile-open')

            : !body.classList.contains(
                'va-sidebar-collapsed'
            );

        menuButton.setAttribute(
            'aria-expanded',
            String(expanded)
        );

        sidebar.inert = !expanded;

    }

    function closeMobileMenu() {

        body.classList.remove('va-mobile-open');

        updateNavigation();

    }

    menuButton.addEventListener('click', () => {

        if (mobile.matches) {

            body.classList.toggle('va-mobile-open');

        } else {

            body.classList.toggle(
                'va-sidebar-collapsed'
            );

        }

        updateNavigation();

    });

    overlay.addEventListener('click', () => {

        closeMobileMenu();

        menuButton.focus();

    });

    document.addEventListener('keydown', (event) => {

        if (
            event.key === 'Escape' &&
            body.classList.contains('va-mobile-open') &&
            !isLoading
        ) {

            closeMobileMenu();

            menuButton.focus();

        }

    });

    sidebar.querySelectorAll('a').forEach((link) => {

        link.addEventListener('click', () => {

            if (mobile.matches) {

                closeMobileMenu();

            }

        });

    });

    mobile.addEventListener('change', () => {

        body.classList.remove('va-mobile-open');

        updateNavigation();

    });

    updateNavigation();

});