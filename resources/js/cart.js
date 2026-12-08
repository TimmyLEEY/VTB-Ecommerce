
document.addEventListener('DOMContentLoaded', () => {

    /* ==========================================
       CONFIGURATION
    ========================================== */

    if (!window.VTBCart) return;

    const get = id => document.getElementById(id);

    const meta = name => document.querySelector(
        `meta[name="${name}"]`
    )?.content;

    const config = {

        csrf: meta('csrf-token'),

        summary: meta('vtb-cart-summary'),

        update: meta('vtb-cart-update'),

        remove: meta('vtb-cart-remove'),

        clear: meta('vtb-cart-clear')

    };


    /* ==========================================
       CART STATE
    ========================================== */

    let cart = window.VTBCart;

    let isBusy = false;

    let needsReview = false;

    let toastTimer = null;


    /* ==========================================
       DOM ELEMENTS
    ========================================== */

    const content = get('vtb-cart-content');

    const empty = get('vtb-cart-empty');

    const itemsContainer = get('vtb-cart-items');

    const itemCount = get('vtb-cart-item-count');

    const subtotal = get('vtb-cart-subtotal');

    const total = get('vtb-cart-total');

    const warning = get('vtb-cart-warning');

    const checkout = get('vtb-cart-checkout');

    const checkoutNote = get('vtb-cart-checkout-note');

    const clearButton = get('vtb-cart-clear-button');

    const clearDialog = get('vtb-cart-clear-dialog');

    const cancelClear = get('vtb-cart-cancel-clear');

    const confirmClear = get('vtb-cart-confirm-clear');

    const loading = get('vtb-cart-loading');

    const toast = get('vtb-cart-toast');


    /* ==========================================
       ELEMENT HELPER
    ========================================== */

    function createElement(tag, className, text) {

        const element = document.createElement(tag);

        if (className) {

            element.className = className;

        }

        if (text !== undefined) {

            element.textContent = String(text);

        }

        return element;

    }


    /* ==========================================
       SAFE PRODUCT LINKS
    ========================================== */

    function safeUrl(value, sameOrigin = true) {

        if (!value) return null;

        try {

            const url = new URL(
                value,
                window.location.origin
            );

            if (!['http:', 'https:'].includes(url.protocol)) {

                return null;

            }

            if (
                sameOrigin &&
                url.origin !== window.location.origin
            ) {

                return null;

            }

            return url.href;

        } catch {

            return null;

        }

    }


    /* ==========================================
       TOAST NOTIFICATIONS
    ========================================== */

    function showToast(message, error = false) {

        if (!toast) return;

        clearTimeout(toastTimer);

        toast.textContent = message;

        toast.classList.toggle('is-error', error);

        toast.classList.add('is-visible');

        toastTimer = setTimeout(() => {

            toast.classList.remove('is-visible');

        }, 4500);

    }


    /* ==========================================
       LOADING STATE
    ========================================== */

    function setLoading(value) {

    isBusy = value;

    if (loading) {

        loading.hidden = !value;

    }

    if (content) {

        content.inert = value;

        content.setAttribute(
            'aria-busy',
            String(value)
        );

    }

    if (clearButton) {

        clearButton.disabled = (

            value ||

            needsReview ||

            !cart?.items?.length

        );

    }

    if (checkout) {

        checkout.disabled = (

            value ||

            needsReview ||

            !cart?.items?.length ||

            cart?.has_unavailable_items ||

            !cart?.can_checkout ||

            !safeUrl(checkout.dataset.checkoutUrl)

        );

    }

}


    /* ==========================================
       VALIDATE SERVER RESPONSE
    ========================================== */

    function validCart(data) {

        return Boolean(

            data &&

            Array.isArray(data.items) &&

            Number.isInteger(data.item_count) &&

            data.item_count >= 0 &&

            Number.isSafeInteger(data.subtotal_minor) &&

            data.subtotal_minor >= 0 &&

            typeof data.subtotal_formatted === 'string' &&

            typeof data.can_checkout === 'boolean'

        );

    }


    /* ==========================================
       CART ITEM IMAGE
    ========================================== */

    function createProductImage(item) {

        const productUrl = safeUrl(item.url);

        const imageUrl = safeUrl(item.image, false);

        const media = createElement(

            productUrl ? 'a' : 'div',

            'vtb-cart-item-image'

        );

        if (productUrl) {

            media.href = productUrl;

            media.setAttribute(
                'aria-label',
                `View ${item.name}`
            );

        }

        if (imageUrl) {

            const image = createElement('img');

            image.src = imageUrl;

            image.alt =
                `${item.name} - ${item.color || ''}`;

            image.loading = 'lazy';

            image.decoding = 'async';

            image.addEventListener('error', () => {

                media.replaceChildren(

                    document.createTextNode('VTB')

                );

            }, { once: true });

            media.appendChild(image);

        } else {

            media.textContent = 'VTB';

        }

        return media;

    }


    /* ==========================================
       PRODUCT INFORMATION
    ========================================== */

    function createProductDetails(item) {

        const details = createElement(
            'div',
            'vtb-cart-item-details'
        );

        const heading = createElement('h3');

        const productUrl = safeUrl(item.url);

        if (productUrl) {

            const link = createElement(
                'a',
                '',
                item.name
            );

            link.href = productUrl;

            heading.appendChild(link);

        } else {

            heading.textContent = item.name;

        }

        const variant = createElement(
            'div',
            'vtb-cart-item-variant'
        );

        if (
            item.color_hex &&
            /^#[0-9a-f]{6}$/i.test(item.color_hex)
        ) {

            const colorDot = createElement(
                'span',
                'vtb-cart-color-dot'
            );

            colorDot.style.backgroundColor =
                item.color_hex;

            colorDot.setAttribute(
                'aria-hidden',
                'true'
            );

            variant.appendChild(colorDot);

        }

        variant.appendChild(

            createElement(

                'span',

                '',

                `${item.color || '—'} / Size ${item.size || '—'}`

            )

        );

        const price = createElement(

            'p',

            'vtb-cart-item-price',

            item.unit_price_formatted

        );

        details.append(

            heading,

            variant,

            price

        );

        if (item.sku) {

            details.appendChild(

                createElement(

                    'p',

                    'vtb-cart-item-sku',

                    `SKU: ${item.sku}`

                )

            );

        }


        /* Stock warning */

        if (!item.available) {

            let message =
                'This selection is currently unavailable.';

            if (
                item.stock > 0 &&
                item.quantity > item.stock
            ) {

                message =
                    `Only ${item.stock} item(s) available. Please reduce your quantity.`;

            }

            details.appendChild(

                createElement(

                    'p',

                    'vtb-cart-item-stock',

                    message

                )

            );

        }


        /* Remove button */

        const remove = createElement(

            'button',

            'vtb-cart-item-remove',

            'Remove'

        );

        remove.type = 'button';

        remove.disabled = needsReview;

        remove.setAttribute(

            'aria-label',

            `Remove ${item.name}, ${item.color}, size ${item.size}`

        );

        remove.addEventListener('click', () => {

            removeItem(item.id);

        });

        details.appendChild(remove);

        return details;

    }


    /* ==========================================
       QUANTITY CONTROLS
    ========================================== */

    function createQuantityControls(item) {

        const controls = createElement(

            'div',

            'vtb-cart-quantity'

        );

        controls.setAttribute(

            'role',

            'group'

        );

        controls.setAttribute(

            'aria-label',

            `Quantity for ${item.name}, ${item.color}, size ${item.size}`

        );

        const minus = createElement(
            'button',
            '',
            '−'
        );

        const plus = createElement(
            'button',
            '',
            '+'
        );

        const quantity = createElement(

            'span',

            '',

            item.quantity

        );

        minus.type = 'button';

        plus.type = 'button';

        minus.setAttribute(
            'aria-label',
            'Decrease quantity'
        );

        plus.setAttribute(
            'aria-label',
            'Increase quantity'
        );

        minus.disabled = (

            needsReview ||

            item.quantity <= 1 ||

            item.max_quantity <= 0

        );

        plus.disabled = (

            needsReview ||

            !item.available ||

            item.quantity >= item.max_quantity

        );

        minus.addEventListener('click', () => {

            if (item.quantity > 1) {

                const newQuantity = Math.min(

                    item.quantity - 1,

                    item.max_quantity

                );

                if (newQuantity >= 1) {

                    updateQuantity(
                        item.id,
                        newQuantity
                    );

                }

            }

        });

        plus.addEventListener('click', () => {

            if (item.quantity < item.max_quantity) {

                updateQuantity(

                    item.id,

                    item.quantity + 1

                );

            }

        });

        controls.append(

            minus,

            quantity,

            plus

        );

        return controls;

    }


    /* ==========================================
       CREATE PRODUCT ROW
    ========================================== */

    function createCartItem(item) {

        const row = createElement(

            'article',

            'vtb-cart-item'

        );

        row.dataset.itemId = item.id;

        const product = createElement(

            'div',

            'vtb-cart-item-product'

        );

        product.append(

            createProductImage(item),

            createProductDetails(item)

        );

        const lineTotal = createElement(

            'div',

            'vtb-cart-line-total',

            item.line_total_formatted

        );

        row.append(

            product,

            createQuantityControls(item),

            lineTotal

        );

        return row;

    }


    /* ==========================================
       RENDER SHOPPING BAG
    ========================================== */

    function renderCart() {

        if (!validCart(cart)) return;

        const hasItems = cart.items.length > 0;

        if (content) {

            content.hidden = !hasItems;

        }

        if (empty) {

            empty.hidden = hasItems;

        }

        if (itemsContainer) {

            const fragment =
                document.createDocumentFragment();

            cart.items.forEach(item => {

                fragment.appendChild(

                    createCartItem(item)

                );

            });

            itemsContainer.replaceChildren(fragment);

        }

        if (itemCount) {

            itemCount.textContent =
                `(${cart.item_count})`;

        }

        if (subtotal) {

            subtotal.textContent =
                cart.subtotal_formatted;

        }

        if (total) {

            total.textContent =
                cart.subtotal_formatted;

        }

        if (warning) {

            warning.hidden =
                !cart.has_unavailable_items;

        }

        if (clearButton) {

            clearButton.disabled =
                !hasItems || needsReview || isBusy;

        }


       /* ==========================================
   CHECKOUT AVAILABILITY
========================================== */

if (checkout) {

    checkout.disabled = (

        !hasItems ||

        isBusy ||

        needsReview ||

        cart.has_unavailable_items ||

        !cart.can_checkout ||

        !safeUrl(checkout.dataset.checkoutUrl)

    );

}

if (checkoutNote) {

    checkoutNote.textContent =

        needsReview

            ? 'Please refresh to confirm your shopping bag.'

            : !hasItems

                ? 'Your shopping bag is empty.'

                : cart.has_unavailable_items

                    ? 'Resolve unavailable items before checkout.'

                    : !cart.can_checkout

                        ? 'Please review your shopping bag before continuing.'

                        : 'Secure checkout powered by Paystack.';

}


        // Notify the global navbar.

        window.dispatchEvent(

            new CustomEvent('vtb:cart-updated', {

                detail: {

                    cart: cart,

                    itemCount: cart.item_count

                }

            })

        );

    }


    /* ==========================================
       SERVER ERROR MESSAGES
    ========================================== */

    function getErrorMessage(data, status) {

        if (status === 419) {

            return 'Your session has expired. Please refresh the page.';

        }

        if (status === 429) {

            return 'Too many requests. Please wait a moment.';

        }

        if (status === 401 || status === 403) {

            return 'Your request could not be authorized.';

        }

        if (status === 404) {

            return 'This item is no longer in your shopping bag.';

        }

        if (status === 422 && data?.errors) {

            const errors = Object.values(

                data.errors

            ).flat();

            const message = errors.find(

                error => typeof error === 'string'

            );

            if (message) return message;

        }

        return 'Unable to update your shopping bag.';

    }


    /* ==========================================
       CART API REQUEST
    ========================================== */

    async function requestCart(
        url,
        method = 'GET',
        body = null
    ) {

        const requestUrl = safeUrl(url);

        if (!requestUrl) {

            throw new Error('Invalid cart endpoint.');

        }

        if (method !== 'GET' && !config.csrf) {

            throw new Error('Missing CSRF token.');

        }

        const controller = new AbortController();

        const timeout = setTimeout(() => {

            controller.abort();

        }, 20000);

        try {

            const options = {

                method,

                credentials: 'same-origin',

                cache: 'no-store',

                redirect: 'error',

                signal: controller.signal,

                headers: {

                    'Accept': 'application/json',

                    'X-Requested-With': 'XMLHttpRequest'

                }

            };

            if (method !== 'GET') {

                options.headers['X-CSRF-TOKEN'] =
                    config.csrf;

            }

            if (body !== null) {

                options.headers['Content-Type'] =
                    'application/json';

                options.body = JSON.stringify(body);

            }

            const response = await fetch(

                requestUrl,

                options

            );

            const data = await response.json();

            if (!response.ok) {

                const error = new Error(

                    getErrorMessage(
                        data,
                        response.status
                    )

                );

                error.status = response.status;

                throw error;

            }

            if (
                data.success !== true ||
                !validCart(data.cart)
            ) {

                throw new Error(
                    'Invalid shopping bag response.'
                );

            }

            return data;

        } finally {

            clearTimeout(timeout);

        }

    }


    /* ==========================================
       REFRESH FROM SERVER
    ========================================== */

    async function refreshCart() {

        const data = await requestCart(

            config.summary,

            'GET'

        );

        cart = data.cart;

        needsReview = false;

        renderCart();

    }


    /* ==========================================
       SECURE CART MUTATION
    ========================================== */

    async function mutateCart(
        url,
        method,
        body = null
    ) {

        if (isBusy || needsReview) return;

        setLoading(true);

        try {

            const data = await requestCart(

                url,

                method,

                body

            );

            cart = data.cart;

            renderCart();

            showToast(

                data.message ||
                'Your shopping bag has been updated.'

            );

        } catch (error) {

            const uncertain = (

                !error.status ||

                error.status >= 500 ||

                error.status === 408

            );

            if (uncertain) {

                // Do not automatically repeat
                // a potentially completed mutation.

                try {

                    await refreshCart();

                    showToast(

                        'Connection interrupted. Your latest shopping bag has been retrieved.',

                        true

                    );

                } catch {

                    needsReview = true;

                    renderCart();

                    showToast(

                        'Unable to confirm your shopping bag. Please refresh before trying again.',

                        true

                    );

                }

            } else {

                showToast(error.message, true);

                if (
                    error.status === 404 ||
                    error.status === 422
                ) {

                    try {

                        await refreshCart();

                    } catch {

                        needsReview = true;

                        renderCart();

                    }

                }

                if (error.status === 419) {

                    needsReview = true;

                    renderCart();

                }

            }

        } finally {

            setLoading(false);

        }

    }


    /* ==========================================
       UPDATE QUANTITY
    ========================================== */

    function updateQuantity(itemId, quantity) {

        if (
            !config.update ||
            !Number.isInteger(quantity) ||
            quantity < 1 ||
            quantity > 100
        ) return;

        const url = config.update.replace(

            '__ITEM__',

            encodeURIComponent(itemId)

        );

        mutateCart(

            url,

            'PATCH',

            { quantity }

        );

    }


    /* ==========================================
       REMOVE ITEM
    ========================================== */

    function removeItem(itemId) {

        if (!config.remove) return;

        const url = config.remove.replace(

            '__ITEM__',

            encodeURIComponent(itemId)

        );

        mutateCart(

            url,

            'DELETE'

        );

    }


    /* ==========================================
       CLEAR SHOPPING BAG
    ========================================== */

    clearButton?.addEventListener('click', () => {

        if (
            isBusy ||
            needsReview ||
            !cart.items.length
        ) return;

        if (
            clearDialog &&
            typeof clearDialog.showModal === 'function'
        ) {

            clearDialog.showModal();

        } else if (

            window.confirm(
                'Remove all items from your shopping bag?'
            )

        ) {

            mutateCart(config.clear, 'DELETE');

        }

    });


    cancelClear?.addEventListener('click', () => {

        clearDialog?.close();

    });


    confirmClear?.addEventListener('click', () => {

        clearDialog?.close();

        mutateCart(

            config.clear,

            'DELETE'

        );

    });


    /* ==========================================
       REFRESH WHEN RETURNING TO THE PAGE
    ========================================== */

    window.addEventListener('pageshow', async event => {

        if (!event.persisted || isBusy) return;

        setLoading(true);

        try {

            await refreshCart();

        } catch {

            needsReview = true;

            renderCart();

            showToast(

                'Please refresh to confirm your shopping bag.',

                true

            );

        } finally {

            setLoading(false);

        }

    });

    /* ==========================================
   PROCEED TO SECURE CHECKOUT
========================================== */

checkout?.addEventListener('click', () => {

    if (isBusy || needsReview) return;

    if (!validCart(cart)) {

        showToast(
            'Please refresh your shopping bag.',
            true
        );

        return;

    }

    if (!cart.items.length) {

        showToast(
            'Your shopping bag is empty.',
            true
        );

        return;

    }

    if (
        !cart.can_checkout ||
        cart.has_unavailable_items
    ) {

        showToast(
            'Please resolve unavailable items before checkout.',
            true
        );

        return;

    }

    const checkoutUrl = safeUrl(
        checkout.dataset.checkoutUrl
    );

    if (!checkoutUrl) {

        showToast(
            'Unable to open checkout. Please refresh the page.',
            true
        );

        return;

    }

    setLoading(true);

    checkout.disabled = true;

    checkout.setAttribute(
        'aria-busy',
        'true'
    );

    checkout.textContent = 'Opening secure checkout...';

    window.location.assign(checkoutUrl);

});


    /* ==========================================
       INITIALIZE
    ========================================== */

    if (!validCart(cart)) {

        showToast(

            'Unable to load your shopping bag.',

            true

        );

        return;

    }

    renderCart();

});
