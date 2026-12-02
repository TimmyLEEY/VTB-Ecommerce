import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Global
                'resources/css/app.css',
                'resources/js/app.js',

                // Shop
                'resources/css/shop.css',
                'resources/js/shop.js',

                // Product details
                'resources/css/product.css',
                'resources/js/product.js',

                // Shopping bag
                'resources/css/cart.css',
                'resources/js/cart.js',

                // Authentication
                'resources/css/auth.css',
                'resources/js/auth.js',

                // Customer account
                'resources/css/account.css',
                'resources/js/account.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});