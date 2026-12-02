/* ==========================================
   VTB WISHLIST PAGE
========================================== */

function initialiseWishlistPage() {

    const page = document.getElementById(
        'vtb-wishlist-page'
    );

    if (!page || page.dataset.initialized) return;

    page.dataset.initialized = 'true';

    const engine = window.VTBWishlist;

    if (!engine) return;

    const mode = page.dataset.mode;

    const grid = document.getElementById('vtb-wl-grid');

    const loading = document.getElementById('vtb-wl-loading');

    const empty = document.getElementById('vtb-wl-empty');

    const error = document.getElementById('vtb-wl-error');

    const pagination = document.getElementById(
        'vtb-wl-pagination'
    );

    const dialog = document.getElementById(
        'vtb-wl-clear-dialog'
    );

    const clearButton = page.querySelector(
        '[data-wishlist-clear]'
    );

    const confirmButton = page.querySelector(
        '[data-wishlist-confirm-clear]'
    );

    let requestVersion = 0;

    let clearing = false;

    let previousIds = null;

    const initialCardIds = [...grid.querySelectorAll(
        '[data-wishlist-card]'
    )].map(card => card.dataset.wishlistCard);


    /* ==========================================
       SAFE DOM ELEMENT CREATION
    ========================================== */

    function element(tag, className, content = null) {

        const node = document.createElement(tag);

        if (className) {

            node.className = className;

        }

        if (content !== null) {

            node.textContent = String(content);

        }

        return node;

    }


    /* ==========================================
       SAFE PRODUCT URL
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
       HEART ICON
    ========================================== */

    function createHeartIcon() {

        const namespace = 'http://www.w3.org/2000/svg';

        const svg = document.createElementNS(
            namespace,
            'svg'
        );

        svg.setAttribute('viewBox', '0 0 24 24');

        svg.setAttribute('fill', 'none');

        svg.setAttribute('stroke', 'currentColor');

        svg.setAttribute('stroke-width', '1.5');

        svg.setAttribute('aria-hidden', 'true');

        const path = document.createElementNS(
            namespace,
            'path'
        );

        path.setAttribute(
            'd',
            'M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z'
        );

        svg.appendChild(path);

        return svg;

    }


    /* ==========================================
       PRODUCT IMAGE PLACEHOLDER
    ========================================== */

    function createPlaceholder() {

        const placeholder = element(
            'div',
            'vtb-wl-placeholder'
        );

        placeholder.append(

            element('strong', '', 'V.'),

            element(
                'span',
                '',
                'VICTORY THROUGH BELIEF'
            )

        );

        return placeholder;

    }


    /* ==========================================
       UNAVAILABLE PRODUCT DATA
    ========================================== */

    function unavailableProduct(id) {

        return {

            id,

            name: 'Unavailable product',

            collection: 'VTB Collection',

            image: null,

            price_formatted: 'Price unavailable',

            original_price_formatted: null,

            in_stock: false,

            stock_label: 'No longer available',

            colors: [],

            url: null

        };

    }


    /* ==========================================
       CREATE PRODUCT CARD
    ========================================== */

    function createProductCard(product) {

        const id = String(product.id);

        const productUrl = safeUrl(product.url);

        const imageUrl = safeUrl(
            product.image,
            false
        );

        const card = element(
            'article',
            'vtb-wl-card'
        );

        card.dataset.wishlistCard = id;


        // Product media

        const media = element(
            'div',
            'vtb-wl-card-media'
        );

        const imageLink = element(

            productUrl ? 'a' : 'div',

            'vtb-wl-image-link'

        );

        if (productUrl) {

            imageLink.href = productUrl;

        }

        if (imageUrl) {

            const image = element('img', '');

            image.alt = product.image_alt ||
                product.name ||
                'VTB product';

            image.loading = 'lazy';

            image.decoding = 'async';

            image.addEventListener('error', () => {

                image.replaceWith(
                    createPlaceholder()
                );

            }, { once: true });

            image.src = imageUrl;

            imageLink.appendChild(image);

        } else {

            imageLink.appendChild(
                createPlaceholder()
            );

        }

        media.appendChild(imageLink);


        // Product badge

        if (!product.in_stock) {

            media.appendChild(

                element(

                    'span',

                    'vtb-wl-badge is-unavailable',

                    'Unavailable'

                )

            );

        } else if (product.is_on_sale) {

            media.appendChild(

                element(

                    'span',

                    'vtb-wl-badge is-sale',

                    `-${Number(product.discount_percentage)}%`

                )

            );

        } else if (product.is_new_arrival) {

            media.appendChild(

                element(

                    'span',

                    'vtb-wl-badge',

                    'New arrival'

                )

            );

        }


        // Saved heart

        const heart = element(
            'button',
            'vtb-wl-heart saved'
        );

        heart.type = 'button';

        heart.dataset.wishlistProduct = id;

        heart.setAttribute(
            'aria-label',
            'Remove product from wishlist'
        );

        heart.setAttribute(
            'aria-pressed',
            'true'
        );

        heart.appendChild(
            createHeartIcon()
        );

        media.appendChild(heart);


        // Product content

        const content = element(
            'div',
            'vtb-wl-card-content'
        );

        const category = element(

            'span',

            'vtb-wl-category',

            product.collection ||
                product.category ||
                'VTB Collection'

        );

        const name = element(
            'h3',
            'vtb-wl-product-name'
        );

        if (productUrl) {

            const nameLink = element(
                'a',
                '',
                product.name
            );

            nameLink.href = productUrl;

            name.appendChild(nameLink);

        } else {

            name.textContent = product.name;

        }


        // Price

        const price = element(
            'div',
            'vtb-wl-price'
        );

        price.appendChild(

            element(

                'strong',

                '',

                product.price_formatted ||
                    'Price unavailable'

            )

        );

        if (product.original_price_formatted) {

            price.appendChild(

                element(

                    'del',

                    '',

                    product.original_price_formatted

                )

            );

        }

        content.append(
            category,
            name,
            price
        );


        // Available colours

        if (
            Array.isArray(product.colors) &&
            product.colors.length
        ) {

            const colors = element(
                'div',
                'vtb-wl-colors'
            );

            product.colors.slice(0, 5)
                .forEach(color => {

                    const swatch = element(

                        'span',

                        `vtb-wl-color ${
                            color.available
                                ? ''
                                : 'is-unavailable'
                        }`

                    );

                    const hex = /^#[a-fA-F0-9]{6}$/
                        .test(color.hex || '')

                        ? color.hex

                        : '#d8d4cc';

                    swatch.style.setProperty(
                        '--swatch-color',
                        hex
                    );

                    swatch.title = color.name;

                    swatch.setAttribute(
                        'aria-label',
                        color.name
                    );

                    colors.appendChild(swatch);

                });

            if (product.colors.length > 5) {

                colors.appendChild(

                    element(

                        'small',

                        '',

                        `+${product.colors.length - 5}`

                    )

                );

            }

            content.appendChild(colors);

        }


        // Stock status

        const stock = element(

            'div',

            `vtb-wl-stock ${
                product.in_stock
                    ? 'is-available'
                    : 'is-unavailable'
            }`

        );

        stock.append(

            element('span', ''),

            document.createTextNode(

                product.stock_label ||
                    'Currently unavailable'

            )

        );

        content.appendChild(stock);


        // Product actions

        const actions = element(
            'div',
            'vtb-wl-card-actions'
        );

        const purchaseButton = element(

            productUrl ? 'a' : 'button',

            product.in_stock && productUrl

                ? 'vtb-wl-primary-button'

                : 'vtb-wl-outline-button',

            productUrl

                ? (
                    product.in_stock

                        ? 'Select options'

                        : 'View product'
                )

                : 'Currently unavailable'

        );

        if (productUrl) {

            purchaseButton.href = productUrl;

            const arrow = element(
                'span',
                '',
                '↗'
            );

            arrow.setAttribute(
                'aria-hidden',
                'true'
            );

            purchaseButton.appendChild(arrow);

        } else {

            purchaseButton.type = 'button';

            purchaseButton.disabled = true;

        }

        const removeButton = element(

            'button',

            'vtb-wl-remove',

            'Remove'

        );

        removeButton.type = 'button';

        removeButton.dataset.wishlistRemove = id;

        actions.append(
            purchaseButton,
            removeButton
        );

        content.appendChild(actions);

        card.append(
            media,
            content
        );

        return card;

    }


    /* ==========================================
       PAGE STATES
    ========================================== */

    function showState(state) {

        loading.hidden = state !== 'loading';

        empty.hidden = state !== 'empty';

        error.hidden = state !== 'error';

        grid.hidden = state !== 'products';

        if (pagination) {

            pagination.hidden =
                state !== 'products';

        }

        page.setAttribute(

            'aria-busy',

            String(state === 'loading')

        );

    }


    /* ==========================================
       LOAD GUEST WISHLIST
    ========================================== */

    async function loadGuestWishlist() {

        const version = ++requestVersion;

        const ids = engine.getIds();

        if (!engine.isReady()) {

            showState('error');

            return;

        }

        if (!ids.length) {

            grid.replaceChildren();

            showState('empty');

            return;

        }

        showState('loading');

        try {

            const data = await engine.getGuestProducts();

            if (version !== requestVersion) return;

            const currentIds = engine.getIds();

            const products = new Map(

                data.products.map(product => [

                    String(product.id),

                    product

                ])

            );

            const fragment = document
                .createDocumentFragment();

            currentIds.forEach(id => {

                const product = products.get(id)
                    || unavailableProduct(id);

                fragment.appendChild(

                    createProductCard(product)

                );

            });

            grid.replaceChildren(fragment);

            showState(

                currentIds.length

                    ? 'products'

                    : 'empty'

            );

            engine.render();

        } catch {

            if (version !== requestVersion) return;

            showState('error');

        }

    }


    /* ==========================================
       SYNCHRONIZE MEMBER WISHLIST
    ========================================== */

    function synchronizeMemberWishlist() {

        if (!engine.isReady()) {

            showState('error');

            return;

        }

        const ids = engine.getIds();

        const saved = new Set(ids);

        const cards = [...grid.querySelectorAll(

            '[data-wishlist-card]'

        )];

        const added = previousIds

            ? ids.some(id => !previousIds.includes(id))

            : ids.some(id =>

                !initialCardIds.includes(id)

            ) && ids.length <= initialCardIds.length;

        previousIds = [...ids];

        if (added) {

            window.location.reload();

            return;

        }

        cards.forEach(card => {

            if (!saved.has(card.dataset.wishlistCard)) {

                card.remove();

            }

        });

        if (!ids.length) {

            grid.replaceChildren();

            showState('empty');

            return;

        }

        if (!grid.children.length) {

            const url = new URL(
                window.location.href
            );

            url.searchParams.delete('page');

            window.location.replace(url.href);

            return;

        }

        showState('products');

        engine.render();

    }


    /* ==========================================
       SYNCHRONIZE PAGE
    ========================================== */

    function synchronizePage() {

        if (mode === 'guest') {

            loadGuestWishlist();

        } else {

            synchronizeMemberWishlist();

        }

    }


    /* ==========================================
       REMOVE PRODUCT
    ========================================== */

    page.addEventListener('click', async event => {

        if (!(event.target instanceof Element)) return;

        const button = event.target.closest(
            '[data-wishlist-remove]'
        );

        if (!button) return;

        event.preventDefault();

        if (engine.isBusy() || !engine.isReady()) return;

        button.disabled = true;

        button.textContent = 'Removing...';

        try {

            await engine.remove(
                button.dataset.wishlistRemove
            );

        } finally {

            if (button.isConnected) {

                button.disabled = false;

                button.textContent = 'Remove';

            }

        }

    });


    /* ==========================================
       CLEAR WISHLIST DIALOG
    ========================================== */

    clearButton?.addEventListener('click', () => {

        if (
            engine.isBusy() ||
            !engine.isReady() ||
            !engine.getCount()
        ) return;

        if (dialog && !dialog.open) {

            dialog.showModal();

        }

    });


    page.querySelectorAll(

        '[data-wishlist-dialog-close]'

    ).forEach(button => {

        button.addEventListener('click', () => {

            if (!clearing) {

                dialog?.close();

            }

        });

    });


    dialog?.addEventListener('cancel', event => {

        if (clearing) {

            event.preventDefault();

        }

    });


    dialog?.addEventListener('click', event => {

        if (
            event.target === dialog &&
            !clearing
        ) {

            dialog.close();

        }

    });


    confirmButton?.addEventListener('click', async () => {

        if (clearing || engine.isBusy()) return;

        clearing = true;

        confirmButton.disabled = true;

        confirmButton.textContent = 'Clearing...';

        const closeButtons = dialog.querySelectorAll(

            '[data-wishlist-dialog-close]'

        );

        closeButtons.forEach(button => {

            button.disabled = true;

        });

        try {

            const success = await engine.clear();

            if (success) {

                dialog.close();

            } else {

                // Close so the global error toast
                // remains visible outside the dialog.

                dialog.close();

            }

        } finally {

            clearing = false;

            confirmButton.disabled = false;

            confirmButton.textContent = 'Clear wishlist';

            closeButtons.forEach(button => {

                button.disabled = false;

            });

        }

    });


    /* ==========================================
       RETRY FAILED REQUEST
    ========================================== */

    page.querySelector(

        '[data-wishlist-retry]'

    )?.addEventListener('click', async () => {

        showState('loading');

        if (engine.isReady() && mode === 'guest') {

            await loadGuestWishlist();

        } else {

            const success = await engine.refresh();

            if (!success) {

                showState('error');

            }

        }

    });


    /* ==========================================
       WISHLIST EVENTS
    ========================================== */

    window.addEventListener(

        'vtb:wishlist-updated',

        synchronizePage

    );

    window.addEventListener(

        'vtb:wishlist-ready',

        () => {

            if (!engine.isReady()) {

                showState('error');

            }

        }

    );


    /* ==========================================
       INITIAL PAGE RENDER
    ========================================== */

    if (engine.isReady()) {

        synchronizePage();

    } else {

        showState('loading');

    }

}


if (document.readyState === 'loading') {

    document.addEventListener(

        'DOMContentLoaded',

        initialiseWishlistPage,

        { once: true }

    );

} else {

    initialiseWishlistPage();

}