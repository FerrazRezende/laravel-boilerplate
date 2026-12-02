import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import path from 'path';
import { defineConfig } from 'vite';

// `base: './'` keeps the built assets relative, so the dist/ opens from any
// shell (Tauri, Electron, a static host) without knowing where it is served.
export default defineConfig({
    base: './',
    resolve: {
        // Slices live outside mobile/, where the root's node_modules (with its own
        // Vue) would win; this pins every import to the copy installed here.
        dedupe: ['vue', 'vue-router', '@vueuse/core', 'reka-ui'],
        alias: {
            '@': path.resolve(import.meta.dirname, './src'),
            '@modules': path.resolve(import.meta.dirname, '../Modules'),
        },
    },
    // Module slices live outside mobile/, so the dev server must be allowed to read them.
    server: { fs: { allow: ['..'] } },
    plugins: [vue(), tailwindcss()],
});
