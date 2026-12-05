import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/sass/app.scss', 
                    'resources/js/app.js',

                    'resources/sass/home.scss',
                    'resources/js/home.js',
                    'resources/js/offline.js',

                    'resources/sass/edit.scss',
                    'resources/js/edit.js',

                    'resources/sass/social.scss',
                    'resources/js/social.js'
                    ],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
