import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import path from 'path';

// The dev server listens on 5173 inside its container, but the browser reaches
// it on whatever host port Compose published, so asset and HMR URLs use that.
const hostPort = Number(process.env.VITE_HOST_PORT ?? 5173);

export default defineConfig({
    server: {
        host: '0.0.0.0',
        origin: `http://localhost:${hostPort}`,
        hmr: {
            host: 'localhost',
            clientPort: hostPort,
        },
    },
    resolve: {
        alias: {
            '@': path.resolve(import.meta.dirname, './resources/js'),
            '@modules': path.resolve(import.meta.dirname, './Modules'),
        },
    },
    plugins: [
        laravel({
            input: 'resources/js/app.js',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
    ],
});
