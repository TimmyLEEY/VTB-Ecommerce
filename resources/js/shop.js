
document.addEventListener('DOMContentLoaded', () => {

    /* ==========================================
       GLOBAL SETTINGS
    ========================================== */


    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    const cards = document.querySelectorAll(
        '[data-product-card]'
    );


    /* ==========================================
       PRODUCT CARD FUNCTIONALITY
    ========================================== */

    cards.forEach(card => {

        const dataElement = card.querySelector(
            '.product-card-data'
        );

        if (!dataElement) return;

        let product;

        try {

            product = JSON.parse(dataElement.textContent);

        } catch (error) {

            console.error('Invalid product data', error);

            return;

        }

        const colors = Array.isArray(product.colors)
            ? product.colors
            : [];


        /* =====================================
           DOM ELEMENTS
        ===================================== */

        const media = card.querySelector('.product-media');

        const frontImage = card.querySelector('.front-image');

        const backImage = card.querySelector('.back-image');

        const placeholder = card.querySelector(
            '.product-placeholder'
        );

        const colorButtons = card.querySelectorAll(
            '.product-color-button'
        );

        const selectedColorLabel = card.querySelector(
            '[data-selected-color]'
        );

        const currentPrice = card.querySelector(
            '[data-current-price]'
        );

        const originalPrice = card.querySelector(
            '[data-original-price]'
        );

        const sizeContainer = card.querySelector(
            '[data-product-sizes]'
        );

        const stockStatus = card.querySelector(
            '[data-card-stock]'
        );

        const badge = card.querySelector(
            '[data-product-badge]'
        );

        const productLinks = card.querySelectorAll(
            '[data-product-link]'
        );


        /* =====================================
           PRODUCT CARD STATE
        ===================================== */

        let selectedColor = product.defaultColor;

        let animationTimer = null;

        let showingBack = false;

        let touchStartX = null;

        let touchStartY = null;

        let suppressClickUntil = 0;



        function getAvailableStock(item) {

            if (!item) return 0;

            const stock = Number(
                item.available_stock ?? item.stock ?? 0
            );

            if (!Number.isSafeInteger(stock) || stock < 0) {

                return 0;

            }

            return stock;

        }


        /* =====================================
           FORMAT CURRENCY
        ===================================== */

        function formatPrice(amount) {

            const value = Number(amount);

            if (!Number.isFinite(value)) return '';

            return `${product.currency || '₦'}${value
                .toLocaleString('en-NG', {

                    minimumFractionDigits: 2,

                    maximumFractionDigits: 2

                })}`;

        }


        /* =====================================
           UPDATE INDIVIDUAL IMAGE
        ===================================== */

        function updateImage(element, image) {

            if (!element) return;

            if (!image || !image.url) {

                element.hidden = true;

                element.removeAttribute('src');

                return;

            }

            element.src = image.url;

            element.alt = image.alt || product.name;

            element.hidden = false;

            element.draggable = false;

        }


        /* =====================================
           RESET MOBILE IMAGE STATE
        ===================================== */

        function resetImagePosition() {

            showingBack = false;

            touchStartX = null;

            touchStartY = null;

            media?.classList.remove(
                'is-showing-back',
                'is-touch-controlled'
            );

            if (frontImage) {

                frontImage.style.opacity = '';

                frontImage.style.visibility = '';

            }

            if (backImage) {

                backImage.style.opacity = '';

                backImage.style.visibility = '';

            }

        }


        /* =====================================
           SHOW FRONT OR BACK IMAGE
        ===================================== */

        function showImage(showBack) {

            if (
                !media ||
                !frontImage ||
                !backImage ||
                !media.classList.contains('has-back') ||
                backImage.hidden
            ) return;

            showingBack = Boolean(showBack);

            media.classList.add(
                'is-touch-controlled'
            );

            media.classList.toggle(
                'is-showing-back',
                showingBack
            );

        }


        /* =====================================
           UPDATE PRODUCT PHOTOGRAPHS
        ===================================== */

        function updateImages(color) {

            if (!media) return;

            const images = Array.isArray(color.images)
                ? color.images
                : [];

            const front = images[0] || null;

            const back = images[1] || null;

            resetImagePosition();

            updateImage(frontImage, front);

            updateImage(backImage, back);

            if (placeholder) {

                placeholder.hidden = Boolean(front);

            }

            media.classList.toggle(
                'has-back',
                Boolean(front && back)
            );

            clearTimeout(animationTimer);

            media.classList.remove('is-switching');

            if (!reducedMotion && front) {

                void media.offsetWidth;

                media.classList.add('is-switching');

                animationTimer = setTimeout(() => {

                    media.classList.remove('is-switching');

                }, 350);

            }

        }


        /* =====================================
           MOBILE IMAGE SWIPE
        ===================================== */

        if (media) {

            media.addEventListener('touchstart', event => {

                if (
                    event.touches.length !== 1 ||
                    event.target.closest('button') ||
                    !media.classList.contains('has-back')
                ) {

                    touchStartX = null;

                    touchStartY = null;

                    return;

                }

                touchStartX = event.touches[0].clientX;

                touchStartY = event.touches[0].clientY;

            }, { passive: true });


            media.addEventListener('touchmove', event => {

                if (event.touches.length > 1) {

                    touchStartX = null;

                    touchStartY = null;

                }

            }, { passive: true });


            media.addEventListener('touchend', event => {

                if (
                    touchStartX === null ||
                    touchStartY === null ||
                    !event.changedTouches.length
                ) return;

                const deltaX =

                    event.changedTouches[0].clientX -
                    touchStartX;

                const deltaY =

                    event.changedTouches[0].clientY -
                    touchStartY;

                touchStartX = null;

                touchStartY = null;

                if (
                    Math.abs(deltaX) < 45 ||
                    Math.abs(deltaX) <= Math.abs(deltaY) ||
                    !media.classList.contains('has-back')
                ) return;

                suppressClickUntil = Date.now() + 400;

                // Swipe left to see the back.
                // Swipe right to see the front.

                showImage(deltaX < 0);

            }, { passive: true });


            media.addEventListener('touchcancel', () => {

                touchStartX = null;

                touchStartY = null;

            });


            // Prevent accidental product navigation
            // immediately after a horizontal swipe.

            media.addEventListener('click', event => {

                if (
                    Date.now() < suppressClickUntil &&
                    event.target.closest('a')
                ) {

                    event.preventDefault();

                    event.stopPropagation();

                }

            }, true);


            // Restore desktop hover behaviour when
            // a mouse is used on a hybrid device.

            media.addEventListener('pointermove', event => {

                if (
                    event.pointerType === 'mouse' &&
                    media.classList.contains('is-touch-controlled')
                ) {

                    resetImagePosition();

                }

            });

        }


        /* =====================================
           UPDATE PRODUCT PRICE
        ===================================== */

        function updatePrice(color) {

            const minPrice = Number(color.minPrice);

            const maxPrice = Number(color.maxPrice);

            if (currentPrice) {

                currentPrice.textContent =

                    maxPrice > minPrice

                        ? `${formatPrice(minPrice)} – ${formatPrice(maxPrice)}`

                        : formatPrice(minPrice);

            }

            if (originalPrice) {

                originalPrice.hidden = !color.onSale;

                originalPrice.textContent = formatPrice(
                    product.originalPrice
                );

            }

        }


        /* =====================================
           UPDATE AVAILABLE SIZES
        ===================================== */

        function updateSizes(color) {

            if (!sizeContainer) return;

            sizeContainer.replaceChildren();

            const sizes = Array.isArray(color.sizes)
                ? color.sizes
                : [];

            sizes.forEach(size => {

                const chip = document.createElement('span');

                chip.className = 'size-chip';

                chip.textContent = size.name;

                if (getAvailableStock(size) <= 0) {

                    chip.classList.add('unavailable');

                    chip.title = 'Out of stock';

                } else {

                    chip.title = 'Available';

                }

                sizeContainer.appendChild(chip);

            });

        }


        /* =====================================
           UPDATE STOCK STATUS
        ===================================== */

        function updateStock(color) {

            if (!stockStatus) return;

            const available = getAvailableStock(color) > 0;

            stockStatus.classList.toggle(
                'is-available',
                available
            );

            stockStatus.classList.toggle(
                'is-unavailable',
                !available
            );

            stockStatus.textContent = available

                ? 'In stock'

                : 'Sold out';

        }


        /* =====================================
           UPDATE PRODUCT BADGE
        ===================================== */

        function updateBadge(color) {

            if (!badge) return;

            badge.classList.remove(
                'sale',
                'sold-out'
            );

            badge.hidden = false;

            if (getAvailableStock(color) <= 0) {

                badge.textContent = 'Sold out';

                badge.classList.add('sold-out');

            } else if (color.onSale) {

                badge.textContent =
                    `-${product.discountPercentage}%`;

                badge.classList.add('sale');

            } else if (product.isNewArrival) {

                badge.textContent = 'New arrival';

            } else {

                badge.hidden = true;

            }

        }


        /* =====================================
           UPDATE PRODUCT LINKS
        ===================================== */

        function updateLinks(color) {

            try {

                const url = new URL(
                    product.url,
                    window.location.origin
                );

                url.searchParams.set(
                    'color',
                    color.name
                );

                productLinks.forEach(link => {

                    link.href = url.toString();

                });

            } catch {

                // Preserve the original links if
                // the product URL is invalid.

            }

        }


        /* =====================================
           SELECT PRODUCT COLOUR
        ===================================== */

        function selectColor(name) {

            const color = colors.find(
                item => item.name === name
            );

            if (!color) return;

            selectedColor = color.name;

            colorButtons.forEach(button => {

                const active =

                    button.dataset.color === selectedColor;

                const buttonColor = colors.find(
                    item => item.name === button.dataset.color
                );

                const soldOut = buttonColor
                    ? getAvailableStock(buttonColor) <= 0
                    : false;

                button.classList.toggle(
                    'is-selected',
                    active
                );

                button.classList.toggle(
                    'is-sold-out',
                    soldOut
                );

                button.setAttribute(
                    'aria-pressed',
                    String(active)
                );

                button.title = soldOut

                    ? `${button.dataset.color} — Sold out`

                    : button.dataset.color;

                button.setAttribute(
                    'aria-label',
                    button.title
                );

            });

            if (selectedColorLabel) {

                selectedColorLabel.textContent =
                    selectedColor;

            }

            updateImages(color);

            updatePrice(color);

            updateSizes(color);

            updateStock(color);

            updateBadge(color);

            updateLinks(color);

        }


        /* =====================================
           COLOUR BUTTON EVENTS
        ===================================== */

        colorButtons.forEach(button => {

            button.addEventListener('click', () => {

                const color = button.dataset.color;

                if (color === selectedColor) return;

                selectColor(color);

            });

        });


        /* =====================================
           INITIALIZE COLOUR BUTTON STATES
        ===================================== */

        colorButtons.forEach(button => {

            const color = colors.find(
                item => item.name === button.dataset.color
            );

            if (!color) return;

            button.classList.toggle(

                'is-sold-out',

                getAvailableStock(color) <= 0

            );

        });

    });



});
