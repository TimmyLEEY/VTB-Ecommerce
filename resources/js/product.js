
document.addEventListener('DOMContentLoaded', () => {

    const product = window.VTBProduct;

    if (!product) return;


    /* ==========================================
       PRODUCT DATA
    ========================================== */

    const variants = Array.isArray(product.variants)
        ? product.variants
        : [];

    const allImages = Array.isArray(product.images)
        ? product.images
        : [];

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    const desktopPointer = window.matchMedia(
        '(hover: hover) and (pointer: fine)'
    );


    /* ==========================================
       PRODUCT STATE
    ========================================== */

    let images = [];

    let currentImageIndex = 0;

    let selectedColor = null;

    let selectedSize = null;

    let selectedVariant = null;

    let quantity = 1;
    let isAddingToBag = false;

    let cartNeedsReview = false;

   const configuredMaximum = Number(
    product.maximumQuantity ?? 100
);

const MAX_CART_QUANTITY =
    Number.isSafeInteger(configuredMaximum) &&
    configuredMaximum > 0
        ? configuredMaximum
        : 100;

    const cartStoreUrl = document.querySelector(
        'meta[name="vtb-cart-store"]'
    )?.content;

    const cartPageUrl = document.querySelector(
        'meta[name="vtb-cart-url"]'
    )?.content;

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content;

    let toastTimer = null;

    let lightboxTrigger = null;

    let suppressImageClickUntil = 0;


    /* ==========================================
       DOM ELEMENTS
    ========================================== */

    const get = id => document.getElementById(id);

    const mainMedia = get('vtb-product-media');

    const mainImage = get('vtb-main-image');

    const thumbnailContainer = get('vtb-product-thumbnails');

    const placeholder = get('vtb-gallery-placeholder');

    const placeholderText = get('vtb-placeholder-text');

    const imageCounter = get('vtb-current-image');

    const totalImages = get('vtb-total-images');

    const galleryCounter = get('vtb-gallery-counter');

    const galleryPrev = get('vtb-gallery-prev');

    const galleryNext = get('vtb-gallery-next');

    const galleryExpand = get('vtb-gallery-expand');

    const badge = get('vtb-product-badge');

    const colorButtons = [
        ...document.querySelectorAll('.vtb-pdp-color')
    ];

    const sizeButtons = [
        ...document.querySelectorAll('.vtb-pdp-size')
    ];

    const colorLabel = get('vtb-selected-color');

    const sizeLabel = get('vtb-selected-size');

    const stockStatus = get('vtb-stock-status');

    const priceElement = get('vtb-product-price');

    const originalPrice = get('vtb-original-price');

    const skuElement = get('vtb-product-sku');

    const quantityInput = get('vtb-quantity');

    const quantityMinus = get('vtb-quantity-minus');

    const quantityPlus = get('vtb-quantity-plus');

    const addToBag = get('vtb-add-to-bag');

    const buyNow = get('vtb-buy-now');


    const toast = get('vtb-product-toast');


    /* ==========================================
       LIGHTBOX ELEMENTS
    ========================================== */

    const lightbox = get('vtb-product-lightbox');

    const lightboxImage = get('vtb-lightbox-image');

    const lightboxCounter = get('vtb-lightbox-counter');

    const lightboxColor = get('vtb-lightbox-color');

    const lightboxClose = get('vtb-lightbox-close');

    const lightboxNext = get('vtb-lightbox-next');

    const lightboxPrev = get('vtb-lightbox-prev');


    /* ==========================================
       TOAST NOTIFICATIONS
    ========================================== */

    function showToast(message) {

        if (!toast) return;

        clearTimeout(toastTimer);

        toast.textContent = message;

        toast.classList.add('is-visible');

        toastTimer = setTimeout(() => {

            toast.classList.remove('is-visible');

        }, 3000);

    }


    /* ==========================================
       CURRENCY FORMATTING
    ========================================== */

    function formatPrice(amount) {

        const value = Number(amount);

        if (!Number.isFinite(value)) return '';

        return `${product.currency || '₦'}${value.toLocaleString(
            'en-NG',
            {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }
        )}`;

    }


    /* ==========================================
       NORMALIZE COLOUR
    ========================================== */

    function normalizeColor(color) {

        return String(color || '')
            .trim()
            .toLowerCase();

    }



    function getAvailableStock(variant) {

    if (!variant) return 0;

    const stock = Number(
        variant.available_stock ?? variant.stock ?? 0
    );

    if (!Number.isSafeInteger(stock) || stock < 0) {

        return 0;

    }

    return stock;
}


function getVariantPurchaseLimit(variant) {

    if (!variant) return 0;

    const availableStock = getAvailableStock(variant);

    const configuredLimit = Number(
        variant.max_quantity ?? MAX_CART_QUANTITY
    );

    if (
        !Number.isSafeInteger(configuredLimit) ||
        configuredLimit < 0
    ) {

        return 0;

    }

    return Math.min(
        availableStock,
        configuredLimit,
        MAX_CART_QUANTITY
    );
}


function isVariantPurchasable(variant) {

    return Boolean(
        variant &&
        getVariantPurchaseLimit(variant) > 0
    );

}


    /* ==========================================
       PRODUCT VARIANT HELPERS
    ========================================== */

    function getColorVariants(color) {

        return variants.filter(variant =>

            normalizeColor(variant.color) ===
            normalizeColor(color)

        );

    }


    function findVariant(color, size) {

        if (!color || !size) return null;

        return variants.find(variant =>

            normalizeColor(variant.color) ===
            normalizeColor(color) &&

            variant.size === size

        ) || null;

    }


 function getColorStock(color) {

    return getColorVariants(color).reduce(

        (total, variant) =>
            total + getAvailableStock(variant),

        0

    );

}


    /* ==========================================
       COLOUR-SPECIFIC IMAGE GALLERY
    ========================================== */
function getColorImages(color) {

    const normalizedColor = normalizeColor(color);

    // No colour selected: display all photographs.

    if (!normalizedColor) {
        return [...allImages];
    }

    // Retrieve photographs assigned to the selected colour.

    const colorImages = allImages.filter(image => {

        const imageColor = normalizeColor(image.color);

        return imageColor !== '' &&
            imageColor === normalizedColor;

    });

    // Retrieve general product photographs.

    const generalImages = allImages.filter(image => {

        return normalizeColor(image.color) === '';

    });

    // Prioritize colour-specific photographs.
    // Fall back to general product photographs.

    return colorImages.length > 0
        ? colorImages
        : generalImages;

}


    /* ==========================================
       REBUILD GALLERY THUMBNAILS
    ========================================== */

    function rebuildThumbnails() {

        if (!thumbnailContainer) return;

        thumbnailContainer.replaceChildren();

        images.forEach((image, index) => {

            const button = document.createElement('button');

            button.type = 'button';

            button.className = 'vtb-pdp-thumbnail';

            button.dataset.imageIndex = index;

            button.setAttribute(
                'aria-label',
                `View product image ${index + 1}`
            );

            button.setAttribute(
                'aria-pressed',
                'false'
            );

            const thumbnail = document.createElement('img');

            thumbnail.src = image.url;

            thumbnail.alt = image.alt || product.name;

            thumbnail.loading = 'lazy';

            thumbnail.decoding = 'async';

            thumbnail.draggable = false;

            button.appendChild(thumbnail);

            button.addEventListener('click', () => {

                setImage(index);

            });

            thumbnailContainer.appendChild(button);

        });

        thumbnailContainer.hidden = images.length === 0;

    }


    /* ==========================================
       UPDATE GALLERY CONTROLS
    ========================================== */

    function updateGalleryControls() {

        const hasImages = images.length > 0;

        const multipleImages = images.length > 1;

        if (galleryPrev) {

            galleryPrev.hidden = !multipleImages;

        }

        if (galleryNext) {

            galleryNext.hidden = !multipleImages;

        }

        if (galleryExpand) {

            galleryExpand.hidden = !hasImages;

        }

        if (galleryCounter) {

            galleryCounter.hidden = !hasImages;

        }

        if (totalImages) {

            totalImages.textContent = String(
                images.length
            ).padStart(2, '0');

        }

        if (lightboxPrev) {

            lightboxPrev.hidden = !multipleImages;

        }

        if (lightboxNext) {

            lightboxNext.hidden = !multipleImages;

        }

        if (mainMedia) {

            mainMedia.classList.toggle(
                'has-no-images',
                !hasImages
            );

        }

    }


    /* ==========================================
       UPDATE FULLSCREEN GALLERY
    ========================================== */

    function updateLightbox() {

        const image = images[currentImageIndex];

        if (lightboxColor) {

            lightboxColor.textContent =
                selectedColor || '';

        }

        if (lightboxImage) {

            if (image) {

                lightboxImage.src = image.url;

                lightboxImage.alt =
                    image.alt || product.name;

                lightboxImage.hidden = false;

            } else {

                lightboxImage.removeAttribute('src');

                lightboxImage.hidden = true;

            }

        }

        if (lightboxCounter) {

            lightboxCounter.textContent = image

                ? `${currentImageIndex + 1} / ${images.length}`

                : '0 / 0';

        }

    }


    /* ==========================================
       DISPLAY SELECTED IMAGE
    ========================================== */

    function setImage(index) {

        if (!images.length || !mainImage) return;

        currentImageIndex =

            (index % images.length + images.length)
            % images.length;

        const image = images[currentImageIndex];

        mainMedia?.classList.remove('is-zoomed');

        mainImage.style.transformOrigin = 'center';

        mainImage.src = image.url;

        mainImage.alt = image.alt || product.name;

        mainImage.hidden = false;

        if (placeholder) {

            placeholder.hidden = true;

        }

        if (imageCounter) {

            imageCounter.textContent = String(
                currentImageIndex + 1
            ).padStart(2, '0');

        }

        thumbnailContainer
            ?.querySelectorAll('.vtb-pdp-thumbnail')
            .forEach((thumbnail, index) => {

                const active = index === currentImageIndex;

                thumbnail.classList.toggle(
                    'is-active',
                    active
                );

                thumbnail.setAttribute(
                    'aria-pressed',
                    String(active)
                );

            });

        updateLightbox();

    }


    /* ==========================================
       REFRESH GALLERY WHEN COLOUR CHANGES
    ========================================== */

    function refreshGallery() {

        images = getColorImages(selectedColor);

        currentImageIndex = 0;

        mainMedia?.classList.remove('is-zoomed');

        if (mainImage) {

            mainImage.style.transformOrigin = 'center';

        }

        rebuildThumbnails();

        updateGalleryControls();

        if (images.length) {

            setImage(0);

        } else {

            if (mainImage) {

                mainImage.hidden = true;

                mainImage.removeAttribute('src');

            }

            if (placeholder) {

                placeholder.hidden = false;

            }

            if (placeholderText) {

                placeholderText.textContent = selectedColor

                    ? `${selectedColor} images coming soon`

                    : 'Image coming soon';

            }

            if (imageCounter) {

                imageCounter.textContent = '00';

            }

            if (lightbox?.open) {

                lightbox.close();

            }

            updateLightbox();

        }

    }


    /* ==========================================
       GALLERY NAVIGATION
    ========================================== */

    function nextImage() {

        if (images.length < 2) return;

        setImage(currentImageIndex + 1);

    }


    function previousImage() {

        if (images.length < 2) return;

        setImage(currentImageIndex - 1);

    }


    galleryNext?.addEventListener(
        'click',
        nextImage
    );

    galleryPrev?.addEventListener(
        'click',
        previousImage
    );


    /* ==========================================
       DESKTOP IMAGE ZOOM
    ========================================== */

    mainImage?.addEventListener('pointerenter', event => {

        if (
            !images.length ||
            !desktopPointer.matches ||
            event.pointerType === 'touch' ||
            reducedMotion
        ) return;

        mainMedia?.classList.add('is-zoomed');

    });


    mainImage?.addEventListener('pointermove', event => {

        if (
            !images.length ||
            !desktopPointer.matches ||
            event.pointerType === 'touch' ||
            reducedMotion ||
            !mainMedia
        ) return;

        const rect = mainMedia.getBoundingClientRect();

        if (!rect.width || !rect.height) return;

        const x = Math.max(
            0,
            Math.min(
                100,
                ((event.clientX - rect.left) / rect.width) * 100
            )
        );

        const y = Math.max(
            0,
            Math.min(
                100,
                ((event.clientY - rect.top) / rect.height) * 100
            )
        );

        mainImage.style.transformOrigin = `${x}% ${y}%`;

        mainMedia.classList.add('is-zoomed');

    });


    mainMedia?.addEventListener('pointerleave', () => {

        mainMedia.classList.remove('is-zoomed');

        if (mainImage) {

            mainImage.style.transformOrigin = 'center';

        }

    });


    /* ==========================================
       FULLSCREEN IMAGE VIEWER
    ========================================== */

    function openLightbox() {

        if (
            !lightbox ||
            !images.length ||
            lightbox.open
        ) return;

        if (typeof lightbox.showModal !== 'function') {

            showToast(
                'Fullscreen viewing is unavailable in this browser.'
            );

            return;

        }

        lightboxTrigger = document.activeElement;

        updateLightbox();

        lightbox.showModal();

        document.body.classList.add('lightbox-open');

        lightboxClose?.focus();

    }


    function closeLightbox() {

        if (!lightbox?.open) return;

        lightbox.close();

    }


    galleryExpand?.addEventListener(
        'click',
        openLightbox
    );


    mainImage?.addEventListener('click', () => {

        if (Date.now() < suppressImageClickUntil) {

            return;

        }

        openLightbox();

    });


    lightboxClose?.addEventListener(
        'click',
        closeLightbox
    );

    lightboxNext?.addEventListener(
        'click',
        nextImage
    );

    lightboxPrev?.addEventListener(
        'click',
        previousImage
    );


    lightbox?.addEventListener('close', () => {

        document.body.classList.remove('lightbox-open');

        if (
            lightboxTrigger instanceof HTMLElement &&
            lightboxTrigger.isConnected &&
            !lightboxTrigger.hidden
        ) {

            lightboxTrigger.focus();

        }

    });


    document.addEventListener('keydown', event => {

        if (!lightbox?.open) return;

        if (event.key === 'ArrowRight') {

            event.preventDefault();

            nextImage();

        }

        if (event.key === 'ArrowLeft') {

            event.preventDefault();

            previousImage();

        }

    });


    /* ==========================================
       MOBILE IMAGE SWIPE
    ========================================== */

    function enableSwipe(element) {

        if (!element) return;

        let startX = null;

        let startY = null;

        element.addEventListener('touchstart', event => {

            if (
                event.touches.length !== 1 ||
                event.target.closest('button')
            ) {

                startX = null;

                startY = null;

                return;

            }

            startX = event.touches[0].clientX;

            startY = event.touches[0].clientY;

        }, { passive: true });


        element.addEventListener('touchmove', event => {

            if (event.touches.length > 1) {

                startX = null;

                startY = null;

            }

        }, { passive: true });


        element.addEventListener('touchend', event => {

            if (
                startX === null ||
                startY === null ||
                !event.changedTouches.length
            ) return;

            const deltaX =
                event.changedTouches[0].clientX - startX;

            const deltaY =
                event.changedTouches[0].clientY - startY;

            startX = null;

            startY = null;

            if (
                Math.abs(deltaX) < 45 ||
                Math.abs(deltaX) <= Math.abs(deltaY) ||
                images.length < 2
            ) return;

            suppressImageClickUntil = Date.now() + 400;

            if (deltaX < 0) {

                nextImage();

            } else {

                previousImage();

            }

        }, { passive: true });


        element.addEventListener('touchcancel', () => {

            startX = null;

            startY = null;

        });

    }


    enableSwipe(mainMedia);

    enableSwipe(
        document.querySelector('.vtb-lightbox-content')
    );


    /* ==========================================
       UPDATE COLOUR BUTTONS
    ========================================== */

    function updateColorButtons() {

        colorButtons.forEach(button => {

            const color = button.dataset.color;

            const active =
                normalizeColor(color) ===
                normalizeColor(selectedColor);

            const exists =
                getColorVariants(color).length > 0;

            const available = getColorStock(color) > 0;

            button.disabled = !exists;

            button.classList.toggle(
                'is-selected',
                active
            );

            button.classList.toggle(
                'is-sold-out',
                !available
            );

            button.setAttribute(
                'aria-pressed',
                String(active)
            );

            button.title = available

                ? color

                : `${color} — Sold out`;

        });

        if (colorLabel) {

            colorLabel.textContent =
                selectedColor || 'Select colour';

        }

    }


    /* ==========================================
       UPDATE SIZE BUTTONS
    ========================================== */

    function updateSizeButtons() {

    sizeButtons.forEach(button => {

        const size = button.dataset.size;

        const variant = findVariant(
            selectedColor,
            size
        );

        const available = isVariantPurchasable(
            variant
        );

        const active =
            selectedSize === size && available;

        button.disabled = !available;

        button.classList.toggle(
            'is-selected',
            active
        );

        button.classList.toggle(
            'is-sold-out',
            !available
        );

        button.setAttribute(
            'aria-pressed',
            String(active)
        );

        button.title = available

            ? `${size} — Available`

            : `${size} — Unavailable`;

        button.setAttribute(
            'aria-label',
            button.title
        );

    });

    if (sizeLabel) {

        sizeLabel.textContent =
            selectedSize || 'Choose your size';

    }

}


    /* ==========================================
       GET CURRENT PRICING
    ========================================== */

    function getPricing() {

        if (selectedVariant) {

            const price = Number(selectedVariant.price);

            return {

                minPrice: price,

                maxPrice: price,

                onSale: Boolean(

                    product.isOnSale &&

                    !selectedVariant.hasPriceOverride &&

                    price < Number(product.originalPrice)

                )

            };

        }

        const colorVariants =
            getColorVariants(selectedColor);

        const availableVariants = colorVariants.filter(

            variant => isVariantPurchasable(variant)

        );

        const pricingVariants = availableVariants.length

            ? availableVariants

            : colorVariants;

        const prices = pricingVariants

            .map(variant => Number(variant.price))

            .filter(Number.isFinite);

        const basePrice = Number(product.basePrice);

        const minPrice = prices.length

            ? Math.min(...prices)

            : basePrice;

        const maxPrice = prices.length

            ? Math.max(...prices)

            : basePrice;

        const onSale = Boolean(

            product.isOnSale &&

            pricingVariants.length > 0 &&

            pricingVariants.every(

                variant => !variant.hasPriceOverride

            ) &&

            maxPrice < Number(product.originalPrice)

        );

        return {

            minPrice,

            maxPrice,

            onSale

        };

    }


    /* ==========================================
       UPDATE PRODUCT BADGE
    ========================================== */

    function updateBadge(pricing) {

        if (!badge) return;

        const stock = selectedVariant

            ? getAvailableStock(selectedVariant)

            : getColorStock(selectedColor);

        badge.hidden = false;

        badge.classList.remove(
            'is-sale',
            'is-sold-out'
        );

        if (stock <= 0) {

            badge.textContent = 'Sold out';

            badge.classList.add('is-sold-out');

        } else if (pricing.onSale) {

            badge.textContent =
                `-${product.discountPercentage}%`;

            badge.classList.add('is-sale');

        } else if (product.isNewArrival) {

            badge.textContent = 'New arrival';

        } else {

            badge.hidden = true;

        }

    }


    /* ==========================================
       DYNAMIC PRODUCT PRICING
    ========================================== */

    function updatePrice() {

        const pricing = getPricing();

        if (priceElement) {

            priceElement.textContent =

                pricing.maxPrice > pricing.minPrice

                    ? `${formatPrice(pricing.minPrice)} – ${formatPrice(pricing.maxPrice)}`

                    : formatPrice(pricing.minPrice);

        }

        if (originalPrice) {

            originalPrice.hidden = !pricing.onSale;

            originalPrice.textContent = formatPrice(
                product.originalPrice
            );

        }

        if (skuElement) {

            skuElement.textContent =
                selectedVariant?.sku || product.sku;

        }

        updateBadge(pricing);

    }


    /* ==========================================
       STOCK AVAILABILITY
    ========================================== */

    function updateStockStatus() {

        if (!stockStatus) return;

        stockStatus.classList.remove(
            'in-stock',
            'low-stock',
            'out-of-stock'
        );

        if (!variants.length) {

            stockStatus.textContent =
                'Currently unavailable.';

            stockStatus.classList.add('out-of-stock');

            return;

        }

        if (!selectedColor) {

            stockStatus.textContent =
                'Please select a colour.';

            return;

        }

        if (getColorStock(selectedColor) <= 0) {

            stockStatus.textContent =
                'This colour is currently out of stock.';

            stockStatus.classList.add('out-of-stock');

            return;

        }

        if (!selectedSize) {

            stockStatus.textContent =
                'Please select your size.';

            return;

        }

        if (
            !selectedVariant ||
            !isVariantPurchasable(selectedVariant)
        ) {

            stockStatus.textContent =
                'This selection is out of stock.';

            stockStatus.classList.add('out-of-stock');

            return;

        }

        const stock = getAvailableStock(selectedVariant);

        const lowStockThreshold = Number(

            selectedVariant.low_stock_threshold ?? 5

        );

        if (stock <= lowStockThreshold) {

            stockStatus.textContent =

                `Only ${stock} ${stock === 1 ? 'item' : 'items'} left in stock.`;

            stockStatus.classList.add('low-stock');

        } else {

            stockStatus.textContent =
                'In stock — Available to order';

            stockStatus.classList.add('in-stock');

        }

    }


    /* ==========================================
       QUANTITY SELECTION
    ========================================== */

    function getMaximumQuantity() {

    return getVariantPurchaseLimit(
        selectedVariant
    );

}

function updateQuantity() {

    const maximum = getMaximumQuantity();

    quantity = maximum > 0

        ? Math.max(
            1,
            Math.min(quantity, maximum)
        )

        : 1;

    if (quantityInput) {

        quantityInput.value = quantity;

        quantityInput.max = Math.max(
            1,
            maximum
        );

        quantityInput.disabled =
            maximum === 0 || isAddingToBag;

    }

    if (quantityMinus) {

        quantityMinus.disabled = (
            maximum === 0 ||
            quantity <= 1 ||
            isAddingToBag
        );

    }

    if (quantityPlus) {

        quantityPlus.disabled = (
            maximum === 0 ||
            quantity >= maximum ||
            isAddingToBag
        );

    }

}


    quantityMinus?.addEventListener('click', () => {

        if (quantity > 1) {

            quantity--;

            updateQuantity();

        }

    });


    quantityPlus?.addEventListener('click', () => {

        if (quantity < getMaximumQuantity()) {

            quantity++;

            updateQuantity();

        }

    });



    /* ==========================================
       PURCHASE BUTTON STATE
    ========================================== */

    const purchaseButtonLabels = new Map();

    [addToBag, buyNow].filter(Boolean).forEach(button => {

        purchaseButtonLabels.set(
            button,
            button.innerHTML
        );

    });


    function canPurchase() {

    return Boolean(

        selectedVariant &&

        selectedColor &&

        selectedSize &&

        isVariantPurchasable(
            selectedVariant
        ) &&

        Number.isSafeInteger(quantity) &&

        quantity >= 1 &&

        quantity <= getMaximumQuantity()

    );

}


    function updatePurchaseButtons() {

        const available = canPurchase();

        const configured = Boolean(
            cartStoreUrl &&
            cartPageUrl &&
            csrfToken
        );

        const disabled = (

            !available ||

            !configured ||

            isAddingToBag ||

            cartNeedsReview

        );

        let title = '';

        if (!configured) {

            title = 'Shopping bag is currently unavailable.';

        } else if (cartNeedsReview) {

            title = 'Please review your shopping bag before trying again.';

        } else if (isAddingToBag) {

            title = 'Processing your request...';

        } else if (!selectedSize) {

            title = 'Please select your size.';

        } else if (!available) {

            title = 'This selection is unavailable.';

        }

        [addToBag, buyNow].filter(Boolean).forEach(button => {

            button.disabled = disabled;

            button.title = title;

            button.setAttribute(
                'aria-busy',
                String(isAddingToBag)
            );

        });

    }


    /* ==========================================
       PURCHASE LOADING STATE
    ========================================== */

    function setPurchaseLoading(
        loading,
        activeButton = null
    ) {

        isAddingToBag = loading;
        updateQuantity();

        [addToBag, buyNow].filter(Boolean).forEach(button => {

            button.classList.toggle(
                'is-processing',
                loading && button === activeButton
            );

            if (loading && button === activeButton) {

                button.innerHTML = `
                <span class="vtb-purchase-spinner"
                      aria-hidden="true"></span>
                <span>Adding to bag...</span>
            `;

            } else {

                button.innerHTML =
                    purchaseButtonLabels.get(button);

            }

        });

        updatePurchaseButtons();

    }


    /* ==========================================
       CART RESPONSE ERROR HANDLING
    ========================================== */

    function getCartErrorMessage(data, status) {

        if (status === 419) {

            return 'Your session has expired. Please refresh the page.';

        }

        if (status === 429) {

            return 'Too many requests. Please wait a moment.';

        }

        if (status === 401 || status === 403) {

            return 'Your request could not be authorized.';

        }

        if (status === 422 && data?.errors) {

            const errors = Object.values(
                data.errors
            ).flat();

            const message = errors.find(
                error => typeof error === 'string'
            );

            if (message) {

                return message;

            }

        }

        if (status === 404) {

            return 'This product or selection is no longer available.';

        }

        return 'Unable to update your shopping bag.';

    }


    /* ==========================================
       SHOPPING BAG CONFIRMATION
    ========================================== */

    let confirmationTimer = null;


    function showBagConfirmation(item, cart) {

        let confirmation = document.getElementById(
            'vtb-bag-confirmation'
        );

        if (!confirmation) {

            confirmation = document.createElement('section');

            confirmation.id = 'vtb-bag-confirmation';

            confirmation.className = 'vtb-bag-confirmation';

            confirmation.setAttribute(
                'aria-label',
                'Shopping bag confirmation'
            );

            document.body.appendChild(confirmation);

        }

        clearTimeout(confirmationTimer);

        confirmation.replaceChildren();


        // Confirmation header.

        const header = document.createElement('div');

        header.className = 'vtb-bag-confirmation-header';

        const heading = document.createElement('strong');

        heading.textContent = 'Added to your bag';

        heading.setAttribute('role', 'status');

        const closeButton = document.createElement('button');

        closeButton.type = 'button';

        closeButton.className = 'vtb-bag-confirmation-close';

        closeButton.setAttribute(
            'aria-label',
            'Close shopping bag confirmation'
        );

        closeButton.textContent = '×';

        closeButton.addEventListener('click', () => {

            clearTimeout(confirmationTimer);

            confirmation.classList.remove('is-visible');

        });

        header.append(heading, closeButton);


        // Product information.

        const content = document.createElement('div');

        content.className = 'vtb-bag-confirmation-content';

        const media = document.createElement('div');

        media.className = 'vtb-bag-confirmation-media';

        if (item.image) {

            const image = document.createElement('img');

            image.src = item.image;

            image.alt = item.name;

            image.decoding = 'async';

            media.appendChild(image);

        } else {

            media.textContent = 'VTB';

        }

        const details = document.createElement('div');

        details.className = 'vtb-bag-confirmation-details';

        const name = document.createElement('h3');

        name.textContent = item.name;

        const variant = document.createElement('p');

        variant.textContent = `${item.color} / ${item.size}`;

        const quantityLabel = document.createElement('p');

        quantityLabel.textContent =
            `Quantity added: ${item.addedQuantity}`;

        const price = document.createElement('strong');

        price.textContent = item.unit_price_formatted;

        details.append(
            name,
            variant,
            quantityLabel,
            price
        );

        content.append(media, details);


        // Shopping bag link.

        const viewBag = document.createElement('a');

        viewBag.className = 'vtb-bag-confirmation-link';

        viewBag.href = cartPageUrl;

        viewBag.textContent =
            `View shopping bag (${cart.item_count})`;


        // Continue shopping button.

        const continueShopping = document.createElement('button');

        continueShopping.type = 'button';

        continueShopping.className =
            'vtb-bag-confirmation-continue';

        continueShopping.textContent = 'Continue shopping';

        continueShopping.addEventListener('click', () => {

            clearTimeout(confirmationTimer);

            confirmation.classList.remove('is-visible');

        });


        confirmation.append(
            header,
            content,
            viewBag,
            continueShopping
        );

        confirmation.classList.add('is-visible');

    }


    /* ==========================================
       HANDLE UNCERTAIN CART REQUESTS
    ========================================== */

    function requireCartReview() {

        cartNeedsReview = true;

        showToast(
            'Unable to confirm your request. Please check your shopping bag before trying again.'
        );

        // Do not automatically retry a POST request.
        // The server may already have added the product.

        if (cartPageUrl && buyNow) {

            let reviewLink = document.getElementById(
                'vtb-cart-review-link'
            );

            if (!reviewLink) {

                reviewLink = document.createElement('a');

                reviewLink.id = 'vtb-cart-review-link';

                reviewLink.className =
                    'vtb-cart-review-link';

                reviewLink.href = cartPageUrl;

                reviewLink.textContent =
                    'Review your shopping bag';

                buyNow.insertAdjacentElement(
                    'afterend',
                    reviewLink
                );

            }

        }

    }


    /* ==========================================
       SECURE ADD TO BAG REQUEST
    ========================================== */

    async function submitToCart(
        redirectToBag = false
    ) {

        if (isAddingToBag || cartNeedsReview) return;

        if (!canPurchase()) {

            showToast(
                'Please select an available colour and size.'
            );

            return;

        }

        if (!cartStoreUrl || !cartPageUrl || !csrfToken) {

            showToast(
                'Shopping bag is temporarily unavailable.'
            );

            return;

        }

        // Capture the exact selection at submission time.

        const submittedVariantId = selectedVariant.id;

        const submittedQuantity = quantity;

        const activeButton = redirectToBag
            ? buyNow
            : addToBag;

        setPurchaseLoading(true, activeButton);

        const controller = new AbortController();

        const timeout = setTimeout(() => {

            controller.abort();

        }, 20000);

        try {

            const response = await fetch(cartStoreUrl, {

                method: 'POST',

                credentials: 'same-origin',

                cache: 'no-store',

                redirect: 'error',

                signal: controller.signal,

                headers: {

                    'Accept': 'application/json',

                    'Content-Type': 'application/json',

                    'X-CSRF-TOKEN': csrfToken,

                    'X-Requested-With': 'XMLHttpRequest'

                },

                body: JSON.stringify({

                    product_variant_id: submittedVariantId,

                    quantity: submittedQuantity

                })

            });


            let data;

            try {

                data = await response.json();

            } catch {

                requireCartReview();

                return;

            }


            if (!response.ok) {

                if (

                    response.status >= 500 ||

                    response.status === 408

                ) {

                    requireCartReview();

                    return;

                }

                showToast(

                    getCartErrorMessage(
                        data,
                        response.status
                    )

                );

                return;

            }


            if (

                data?.success !== true ||

                !data.cart ||

                !Array.isArray(data.cart.items) ||

                !Number.isInteger(data.cart.item_count)

            ) {

                requireCartReview();

                return;

            }


            // The server is the authoritative source
            // for cart quantities and financial totals.

            const cart = data.cart;

            const addedItem = cart.items.find(item =>

                String(item.variant_id) ===
                String(submittedVariantId)

            );

            if (!addedItem) {

                requireCartReview();

                return;

            }


            // Notify other components, including the navbar.

            window.dispatchEvent(

                new CustomEvent('vtb:cart-updated', {

                    detail: {

                        cart: cart,

                        itemCount: cart.item_count

                    }

                })

            );


            // Buy Now temporarily leads to the bag.

            if (redirectToBag) {

                window.location.assign(cartPageUrl);

                return;

            }


            // Display confirmation using server data.

            showBagConfirmation({

                ...addedItem,

                addedQuantity: submittedQuantity

            }, cart);


        } catch (error) {

            // A network error does not necessarily mean
            // the server failed to add the item.

            requireCartReview();

        } finally {

            clearTimeout(timeout);

            setPurchaseLoading(false);

        }

    }


    /* ==========================================
       PURCHASE BUTTON EVENTS
    ========================================== */

    addToBag?.addEventListener('click', event => {

        event.preventDefault();

        submitToCart(false);

    });


    buyNow?.addEventListener('click', event => {

        event.preventDefault();

        submitToCart(true);

    });



    /* ==========================================
       UPDATE SELECTED VARIANT
    ========================================== */

    function updateVariant() {

        selectedVariant = findVariant(
            selectedColor,
            selectedSize
        );

        updateColorButtons();

        updateSizeButtons();

        updatePrice();

        updateStockStatus();

        updateQuantity();

        updatePurchaseButtons();

    }


    /* ==========================================
       UPDATE PRODUCT URL
    ========================================== */

    function updateProductUrl() {

        try {

            const url = new URL(window.location.href);

            if (selectedColor) {

                url.searchParams.set(
                    'color',
                    selectedColor
                );

            } else {

                url.searchParams.delete('color');

            }

            window.history.replaceState(

                window.history.state,

                '',

                url.toString()

            );

        } catch {

            // Colour selection should continue
            // even if URL updating is unavailable.

        }

    }


    /* ==========================================
       COLOUR BUTTON EVENTS
    ========================================== */

    colorButtons.forEach(button => {

    button.addEventListener('click', () => {

        if (isAddingToBag) return;

        const newColor = button.dataset.color;

            if (!getColorVariants(newColor).length) return;

            if (
                normalizeColor(newColor) ===
                normalizeColor(selectedColor)
            ) return;

            selectedColor = newColor;

            const matchingVariant = findVariant(
                selectedColor,
                selectedSize
            );

            if (
                !matchingVariant ||
                !isVariantPurchasable(matchingVariant)
            ) {

                selectedSize = null;

            }

            quantity = 1;

            refreshGallery();

            updateVariant();

            updateProductUrl();

        });

    });


    /* ==========================================
       SIZE BUTTON EVENTS
    ========================================== */

    sizeButtons.forEach(button => {

        button.addEventListener('click', () => {

            if (isAddingToBag) return;

            const size = button.dataset.size;

            const variant = findVariant(
                selectedColor,
                size
            );

            if (
                !variant ||
                Number(variant.stock) <= 0
            ) return;

            selectedSize = size;

            quantity = 1;

            updateVariant();

        });

    });




    /* ==========================================
       RECENTLY VIEWED PRODUCTS
    ========================================== */

    function saveRecentlyViewed() {

        try {

            const key = 'vtb-recently-viewed';

            const stored = JSON.parse(

                localStorage.getItem(key) || '[]'

            );

            const history = Array.isArray(stored)

                ? stored.map(String)

                : [];

            const productId = String(product.id);

            const updated = [

                productId,

                ...history.filter(id => id !== productId)

            ].slice(0, 12);

            localStorage.setItem(

                key,

                JSON.stringify(updated)

            );

        } catch {

            // Product browsing should continue
            // when browser storage is unavailable.

        }

    }


    /* ==========================================
       INITIALIZE PRODUCT PAGE
    ========================================== */

    function initializeProduct() {

        const requestedColor = product.selectedColor;

        const requestedVariant = requestedColor

            ? variants.find(variant =>

                normalizeColor(variant.color) ===
                normalizeColor(requestedColor)

            )

            : null;

        const availableVariant = variants.find(

            variant => isVariantPurchasable(variant)

        );

        selectedColor =

            requestedVariant?.color ||

            availableVariant?.color ||

            variants[0]?.color ||

            null;

        // Customers must deliberately select a size.

        selectedSize = null;

        quantity = 1;

        refreshGallery();

        updateVariant();

        saveRecentlyViewed();

    }


    initializeProduct();

});
