import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
    plugins: [
        tailwindcss(),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/landing.js', 'resources/js/tools.js',
                'resources/js/pages.js', 'resources/js/seminar-room.js', 'resources/js/seminar-p2p.js'],
            refresh: true,
        }),
    ],
})
