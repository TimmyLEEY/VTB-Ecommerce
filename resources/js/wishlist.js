/* ==========================================
   VTB GLOBAL WISHLIST ENGINE
========================================== */

const WISHLIST_KEY = 'vtb-wishlist';

const SYNC_KEY = 'vtb-wishlist-sync';

const MAX_ITEMS = 100;

const REQUEST_TIMEOUT = 15000;

let initialized = false;
let ready = false;
let busy = false;
let authenticated = false;
let configuration = null;
let savedProducts = new Set();
let toastTimer = null;
let lastRefresh = 0;


/* ==========================================
   NORMALIZE PRODUCT IDS
========================================== */

function normalizeId(value) {

    const text = String(value ?? '');

    if (!/^[1-9]\d*$/.test(text)) return null;

    const id = Number(text);

    return Number.isSafeInteger(id)
        ? String(id)
        : null;

}


function normalizeIds(values) {

    if (!Array.isArray(values)) return [];

    return [...new Set(
        values
            .map(normalizeId)
            .filter(Boolean)
    )].slice(0, MAX_ITEMS);

}


/* ==========================================
   GUEST WISHLIST STORAGE
========================================== */

function readGuestWishlist() {

    try {

        return normalizeIds(
            JSON.parse(
                localStorage.getItem(WISHLIST_KEY) || '[]'
            )
        );

    } catch {

        return [];

    }

}


function writeGuestWishlist(ids) {

    localStorage.setItem(
        WISHLIST_KEY,
        JSON.stringify(normalizeIds(ids))
    );

}


/* ==========================================
   GLOBAL NOTIFICATIONS
========================================== */

function showToast(message, type = 'success') {

    let toast = document.getElementById(
        'vtb-wishlist-toast'
    );

    if (!toast) {

        toast = document.createElement('div');

        toast.id = 'vtb-wishlist-toast';

        toast.className = 'vtb-wishlist-toast';

        toast.setAttribute('role', 'status');

        toast.setAttribute('aria-live', 'polite');

        document.body.appendChild(toast);

    }

    clearTimeout(toastTimer);

    toast.textContent = message;

    toast.dataset.type = type;

    toast.classList.add('is-visible');

    toastTimer = setTimeout(() => {

        toast.classList.remove('is-visible');

    }, 3500);

}


/* ==========================================
   WISHLIST CONFIGURATION
========================================== */

function getConfiguration() {

    const element = document.getElementById(
        'vtb-wishlist-config'
    );

    if (!element) return null;

    try {

        return JSON.parse(element.textContent);

    } catch {

        return null;

    }

}


/* ==========================================
   VALIDATE SAME-ORIGIN ENDPOINTS
========================================== */

function validateUrl(value) {

    if (!value) {
        throw new Error('Wishlist endpoint unavailable.');
    }

    const url = new URL(
        value,
        window.location.origin
    );

    if (
        url.origin !== window.location.origin ||
        !['http:', 'https:'].includes(url.protocol)
    ) {

        throw new Error('Invalid wishlist endpoint.');

    }

    return url.href;

}


/* ==========================================
   REQUEST ERROR HANDLING
========================================== */

function getErrorMessage(data, status) {

    if (status === 401) {

        return 'Your session has expired. Please sign in again.';

    }

    if (status === 403) {

        return 'Your account cannot perform this action.';

    }

    if (status === 419) {

        return 'Your session has expired. Please refresh the page.';

    }

    if (status === 429) {

        return 'Too many requests. Please wait a moment.';

    }

    if (status === 422 && data?.errors) {

        const message = Object.values(data.errors)
            .flat()
            .find(error => typeof error === 'string');

        if (message) return message;

    }

    if (status === 404) {

        return 'This product is no longer available.';

    }

    return 'Unable to update your wishlist. Please try again.';

}


/* ==========================================
   SECURE LARAVEL REQUESTS
========================================== */

async function request(
    endpoint,
    method = 'GET',
    body = null
) {

    const url = validateUrl(endpoint);

    const csrfToken =
        document.querySelector(
            'meta[name="csrf-token"]'
        )?.content ||
        configuration?.csrfToken;

    const controller = new AbortController();

    const timeout = setTimeout(() => {

        controller.abort();

    }, REQUEST_TIMEOUT);

    const headers = {

        'Accept': 'application/json',

        'X-Requested-With': 'XMLHttpRequest'

    };

    if (method !== 'GET') {

        if (!csrfToken) {

            clearTimeout(timeout);

            throw new Error(
                'Please refresh the page before continuing.'
            );

        }

        headers['X-CSRF-TOKEN'] = csrfToken;

        headers['Content-Type'] = 'application/json';

    }

    try {

        const response = await fetch(url, {

            method,

            credentials: 'same-origin',

            cache: 'no-store',

            redirect: 'error',

            signal: controller.signal,

            headers,

            ...(body !== null
                ? { body: JSON.stringify(body) }
                : {})

        });

        let data;

        try {

            data = await response.json();

        } catch {

            throw new Error(
                'Unable to confirm the wishlist response.'
            );

        }

        if (!response.ok) {

            const error = new Error(
                getErrorMessage(data, response.status)
            );

            error.status = response.status;

            throw error;

        }

        if (data?.success !== true) {

            throw new Error(
                'Invalid wishlist response.'
            );

        }

        return data;

    } finally {

        clearTimeout(timeout);

    }

}


/* ==========================================
   VALIDATE SERVER WISHLIST SUMMARY
========================================== */

function validateSummary(data) {

    if (
        !Array.isArray(data?.product_ids) ||
        !Number.isSafeInteger(data?.count) ||
        data.count < 0 ||
        data.count > MAX_ITEMS
    ) {

        throw new Error(
            'Invalid wishlist summary.'
        );

    }

    const ids = normalizeIds(data.product_ids);

    if (
        ids.length !== data.count ||
        ids.length !== data.product_ids.length
    ) {

        throw new Error(
            'Wishlist summary could not be verified.'
        );

    }

    return ids;

}


/* ==========================================
   IDENTIFY WISHLIST BUTTON PRODUCT
========================================== */

function getButtonProductId(button) {

    if (!button) return null;

    return normalizeId(

        button.dataset.wishlistProduct ||

        button.dataset.product ||

        (
            button.id === 'vtb-product-wishlist'

                ? window.VTBProduct?.id

                : null
        )

    );

}


/* ==========================================
   ALL PRODUCT WISHLIST BUTTONS
========================================== */

function getWishlistButtons() {

    return document.querySelectorAll(

        '.wishlist-button[data-product], ' +

        '#vtb-product-wishlist, ' +

        '[data-wishlist-product]'

    );

}


/* ==========================================
   SYNCHRONIZE PRODUCT HEARTS
========================================== */

function updateWishlistButtons() {

    getWishlistButtons().forEach(button => {

        const id = getButtonProductId(button);

        if (!id) return;

        const saved = ready && savedProducts.has(id);

        const mainProductButton =
            button.id === 'vtb-product-wishlist';

        button.classList.toggle(

            mainProductButton ? 'is-saved' : 'saved',

            saved

        );

        button.setAttribute(

            'aria-pressed',

            String(saved)

        );

        button.setAttribute(

            'aria-label',

            saved

                ? 'Remove product from wishlist'

                : 'Save product to wishlist'

        );

        button.title = saved

            ? 'Remove from wishlist'

            : 'Save to wishlist';

        button.disabled = busy || !ready;

        button.setAttribute(

            'aria-busy',

            String(busy)

        );

        button.classList.toggle(

            'is-wishlist-processing',

            busy

        );

        if (mainProductButton) {

            const label = button.querySelector('span');

            if (label) {

                label.textContent = saved
                    ? 'Saved'
                    : 'Save';

            }

        }

    });

}


/* ==========================================
   NAVBAR WISHLIST COUNTER
========================================== */

function updateWishlistCounter() {

    const count = savedProducts.size;

    const displayCount = count > 99

        ? '99+'

        : String(count);

    const counter = document.getElementById(
        'vtb-wishlist-count'
    );

    const navbarButton = document.getElementById(
        'vtb-navbar-wishlist'
    );

    if (counter) {

        counter.textContent = displayCount;

        counter.hidden = !ready || count === 0;

    }

    document.querySelectorAll(
        '[data-wishlist-count]'
    ).forEach(element => {

        element.textContent = ready
            ? displayCount
            : '—';

    });

    const description = ready

        ? `Saved products, ${count} ${count === 1 ? 'item' : 'items'}`

        : 'Saved products, count unavailable';

    navbarButton?.setAttribute(
        'aria-label',
        description
    );

    navbarButton?.setAttribute(
        'title',
        description
    );

}


/* ==========================================
   UPDATE ALL WISHLIST COMPONENTS
========================================== */

function renderWishlist() {

    updateWishlistButtons();

    updateWishlistCounter();

    document.querySelectorAll(
        '[data-wishlist-clear]'
    ).forEach(button => {

        button.disabled =
            busy ||
            !ready ||
            savedProducts.size === 0;

    });

}


/* ==========================================
   BROADCAST WISHLIST CHANGES
========================================== */

function publishWishlist() {

    renderWishlist();

    window.dispatchEvent(

        new CustomEvent('vtb:wishlist-updated', {

            detail: {

                count: savedProducts.size,

                productIds: [...savedProducts],

                authenticated,

                ready

            }

        })

    );

}


/* ==========================================
   APPLY AUTHORITATIVE SERVER STATE
========================================== */

function applySummary(data) {

    const ids = validateSummary(data);

    savedProducts = new Set(ids);

    ready = true;

    lastRefresh = Date.now();

    publishWishlist();

}


/* ==========================================
   CROSS-TAB INVALIDATION SIGNAL
========================================== */

function notifyOtherTabs() {

    try {

        localStorage.setItem(

            SYNC_KEY,

            `${Date.now()}-${Math.random()}`

        );

    } catch {

        // Server wishlist remains functional
        // when localStorage is unavailable.

    }

}


/* ==========================================
   GLOBAL LOADING STATE
========================================== */

function setBusy(value) {

    busy = Boolean(value);

    renderWishlist();

}


/* ==========================================
   FETCH CUSTOMER WISHLIST
========================================== */

async function refreshWishlist() {

    if (!configuration || busy) return false;

    if (!authenticated) {

        savedProducts = new Set(
            readGuestWishlist()
        );

        ready = true;

        publishWishlist();

        return true;

    }

    setBusy(true);

    try {

        const data = await request(
            configuration.summaryUrl
        );

        applySummary(data);

        return true;

    } catch (error) {

        ready = false;

        savedProducts.clear();

        publishWishlist();

        return false;

    } finally {

        setBusy(false);

    }

}


/* ==========================================
   MERGE GUEST WISHLIST AFTER SIGN IN
========================================== */

async function mergeGuestWishlist() {

    if (!authenticated || busy) return false;

    const guestIds = readGuestWishlist();

    if (!guestIds.length) return false;

    setBusy(true);

    try {

        const data = await request(

            configuration.mergeUrl,

            'POST',

            {
                product_ids: guestIds.map(Number)
            }

        );

        const confirmedIds = validateSummary(data);

        const confirmed = new Set(confirmedIds);

        // Preserve IDs that were not confirmed
        // as saved by the server.

        const remaining = readGuestWishlist()
            .filter(id => !confirmed.has(id));

        let storageUpdated = true;

        try {

            writeGuestWishlist(remaining);

        } catch {

            storageUpdated = false;

        }

        applySummary(data);

        notifyOtherTabs();

        if (!storageUpdated) {

            showToast(

                'Wishlist synchronized, but browser storage could not be updated.',

                'error'

            );

        } else if (remaining.length) {

            showToast(

                'Some saved products could not be transferred to your account.',

                'error'

            );

        } else if (Number(data.merged_count) > 0) {

            showToast(
                'Your saved products are now in your account.'
            );

        }

        return true;

    } catch {

        // Never delete the guest wishlist
        // when the merge request fails.

        showToast(

            'Your guest wishlist could not be synchronized. Your saved items have been retained.',

            'error'

        );

        return false;

    } finally {

        setBusy(false);

    }

}


/* ==========================================
   CUSTOMER WISHLIST REMOVE ENDPOINT
========================================== */

function getRemoveUrl(productId) {

    const template = configuration?.removeUrl;

    if (!template || !template.includes('__PRODUCT__')) {

        throw new Error(
            'Wishlist removal endpoint unavailable.'
        );

    }

    return template.replace(

        '__PRODUCT__',

        encodeURIComponent(productId)

    );

}


/* ==========================================
   ADD OR REMOVE WISHLIST PRODUCT
========================================== */

async function toggleWishlist(productId) {

    const id = normalizeId(productId);

    if (!id || busy || !ready) return false;

    const alreadySaved = savedProducts.has(id);

    if (
        !alreadySaved &&
        savedProducts.size >= MAX_ITEMS
    ) {

        showToast(

            `Your wishlist can contain up to ${MAX_ITEMS} products.`,

            'error'

        );

        return false;

    }

    setBusy(true);

    let requiresRefresh = false;

    try {

        if (authenticated) {

            const data = alreadySaved

                ? await request(

                    getRemoveUrl(id),

                    'DELETE'

                )

                : await request(

                    configuration.storeUrl,

                    'POST',

                    {
                        product_id: Number(id)
                    }

                );

            applySummary(data);

            notifyOtherTabs();

        } else {

            const current = new Set(
                readGuestWishlist()
            );

            if (alreadySaved) {

                current.delete(id);

            } else {

                if (
                    !current.has(id) &&
                    current.size >= MAX_ITEMS
                ) {

                    throw new Error(
                        'Your wishlist is full.'
                    );

                }

                current.add(id);

            }

            writeGuestWishlist([...current]);

            savedProducts = current;

            publishWishlist();

        }

        const saved = savedProducts.has(id);

        showToast(

            saved

                ? 'Added to your wishlist.'

                : 'Removed from your wishlist.'

        );

        return true;

    } catch (error) {

        requiresRefresh = authenticated;

        showToast(

            error.name === 'AbortError'

                ? 'Unable to confirm your request. Synchronizing your wishlist.'

                : error.message || 'Unable to update your wishlist.',

            'error'

        );

        return false;

    } finally {

        if (requiresRefresh) {

            ready = false;

        }

        setBusy(false);

        if (requiresRefresh) {

            await refreshWishlist();

        }

    }

}


/* ==========================================
   REMOVE A SAVED PRODUCT
========================================== */

async function removeWishlistItem(productId) {

    const id = normalizeId(productId);

    if (!id || !ready || busy) return false;

    if (!savedProducts.has(id)) return true;

    return toggleWishlist(id);

}


/* ==========================================
   CLEAR ENTIRE WISHLIST
========================================== */

async function clearWishlist() {

    if (
        busy ||
        !ready ||
        !savedProducts.size
    ) return false;

    setBusy(true);

    let requiresRefresh = false;

    try {

        if (authenticated) {

            const data = await request(

                configuration.clearUrl,

                'DELETE'

            );

            applySummary(data);

            notifyOtherTabs();

        } else {

            writeGuestWishlist([]);

            savedProducts.clear();

            publishWishlist();

        }

        showToast(
            'Your wishlist has been cleared.'
        );

        return true;

    } catch (error) {

        requiresRefresh = authenticated;

        showToast(

            error.message ||
                'Unable to clear your wishlist.',

            'error'

        );

        return false;

    } finally {

        if (requiresRefresh) {

            ready = false;

        }

        setBusy(false);

        if (requiresRefresh) {

            await refreshWishlist();

        }

    }

}


/* ==========================================
   FETCH GUEST PRODUCT INFORMATION
========================================== */

async function getGuestProducts() {

    const ids = readGuestWishlist();

    if (!ids.length) {

        return {

            success: true,

            products: [],

            count: 0,

            product_ids: [],

            unavailable_product_ids: []

        };

    }

    const data = await request(

        configuration.guestProductsUrl,

        'POST',

        {
            product_ids: ids.map(Number)
        }

    );

    if (
        !Array.isArray(data.products) ||
        !Array.isArray(data.unavailable_product_ids)
    ) {

        throw new Error(
            'Invalid wishlist product information.'
        );

    }

    return data;

}


/* ==========================================
   GLOBAL PRODUCT BUTTON EVENTS
========================================== */

function registerProductEvents() {

    document.addEventListener('click', event => {

        if (!(event.target instanceof Element)) return;

        const button = event.target.closest(

            '.wishlist-button[data-product], ' +

            '#vtb-product-wishlist, ' +

            '[data-wishlist-product]'

        );

        if (!button) return;

        event.preventDefault();

        event.stopPropagation();

        if (busy || !ready) return;

        const id = getButtonProductId(button);

        if (!id) return;

        toggleWishlist(id);

    });

}


/* ==========================================
   CROSS-TAB SYNCHRONIZATION
========================================== */

function registerSynchronizationEvents() {

    window.addEventListener('storage', event => {

        if (authenticated) {

            if (

                event.key === SYNC_KEY ||

                event.key === null

            ) {

                refreshWishlist();

            }

        } else if (

            event.key === WISHLIST_KEY ||

            event.key === null

        ) {

            refreshWishlist();

        }

    });


    document.addEventListener(

        'visibilitychange',

        () => {

            if (

                document.visibilityState === 'visible' &&

                Date.now() - lastRefresh > 2000

            ) {

                refreshWishlist();

            }

        }

    );


    window.addEventListener('online', () => {

        refreshWishlist();

    });


    window.addEventListener('pageshow', event => {

        if (event.persisted) {

            window.location.reload();

        }

    });

}


/* ==========================================
   PUBLIC WISHLIST INTERFACE
========================================== */

window.VTBWishlist = Object.freeze({

    toggle: toggleWishlist,

    remove: removeWishlistItem,

    clear: clearWishlist,

    refresh: refreshWishlist,

    getGuestProducts,

    render: renderWishlist,

    notify: showToast,

    getIds() {

        return [...savedProducts];

    },

    getCount() {

        return savedProducts.size;

    },

    isSaved(productId) {

        const id = normalizeId(productId);

        return ready && savedProducts.has(id);

    },

    isAuthenticated() {

        return authenticated;

    },

    isReady() {

        return ready;

    },

    isBusy() {

        return busy;

    }

});


/* ==========================================
   INITIALIZE GLOBAL WISHLIST
========================================== */

async function initialiseWishlist() {

    if (initialized) return;

    configuration = getConfiguration();

    if (!configuration) return;

    initialized = true;

    authenticated =
        configuration.authenticated === true;

    registerProductEvents();

    registerSynchronizationEvents();

    renderWishlist();

    if (authenticated) {

        const merged = await mergeGuestWishlist();

        if (!merged) {

            await refreshWishlist();

        }

    } else {

        await refreshWishlist();

    }

    window.dispatchEvent(

        new CustomEvent('vtb:wishlist-ready', {

            detail: {

                authenticated,

                ready,

                count: savedProducts.size

            }

        })

    );

}


/* ==========================================
   APPLICATION STARTUP
========================================== */

if (document.readyState === 'loading') {

    document.addEventListener(

        'DOMContentLoaded',

        initialiseWishlist,

        { once: true }

    );

} else {

    initialiseWishlist();

}