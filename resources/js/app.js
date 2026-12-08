import { createStore } from './store';
import './wishlist';
import './wishlist-page';
import '../css/checkout.css';
import './checkout';
import './payment-processing';

let destroyStore = null;
let showroomObserver = null;
let storeStarted = false;


/* ==========================================
   VTB 3D SHOWROOM
========================================== */

function initialiseStore() {

    const container = document.getElementById(
        'vtb-hero-scene'
    );

    if (!container) return;


    function startStore() {

        if (storeStarted) return;

        try {

            const canvas = document.createElement('canvas');

            const gl =
                canvas.getContext('webgl2') ||
                canvas.getContext('webgl');

            if (!gl) {

                container.innerHTML = `
                    <div class="flex h-full items-center justify-center p-8 text-center">
                        <p class="text-sm text-white">
                            Your browser does not support this 3D experience.
                        </p>
                    </div>
                `;

                return;

            }

            destroyStore = createStore(container);

            storeStarted = true;

            console.log('VTB showroom initialized');

        } catch (error) {

            console.error(
                'VTB showroom failed to load:',
                error
            );

        }

    }


    /* ==========================================
       SHOWROOM VIEWPORT OBSERVER
    ========================================== */

    if ('IntersectionObserver' in window) {

        showroomObserver = new IntersectionObserver(

            (entries) => {

                if (entries[0].isIntersecting) {

                    startStore();

                    if (storeStarted) {

                        showroomObserver.disconnect();

                        showroomObserver = null;

                    }

                }

            },

            {
                root: null,
                rootMargin: '200px 0px',
                threshold: 0
            }

        );

        showroomObserver.observe(container);

    } else {

        startStore();

    }

}


/* ==========================================
   APPLICATION INITIALIZATION
========================================== */

if (document.readyState === 'loading') {

    document.addEventListener(
        'DOMContentLoaded',
        initialiseStore
    );

} else {

    initialiseStore();

}


/* ==========================================
   SHOWROOM CLEANUP
========================================== */

window.addEventListener('beforeunload', () => {

    showroomObserver?.disconnect();

    if (destroyStore) {

        destroyStore();

        destroyStore = null;

    }

});