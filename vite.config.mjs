import { defineConfig } from 'vite';

// Builds the Service bundle to public/js/app.js (a classic IIFE, as Blade inline
// scripts rely on the global jQuery) and its stylesheet to public/css/app.css.
export default defineConfig(({ mode }) => ({
    base: '/',
    publicDir: false,
    build: {
        outDir: 'public',
        emptyOutDir: false,
        copyPublicDir: false,
        cssCodeSplit: false,
        minify: mode !== 'development',
        rollupOptions: {
            input: 'resources/assets/js/app.js',
            output: {
                format: 'iife',
                entryFileNames: 'js/app.js',
                assetFileNames: (asset) => (
                    asset.names?.some((name) => name.endsWith('.css'))
                        ? 'css/app.css'
                        : 'build/assets/[name]-[hash][extname]'
                ),
            },
        },
    },
}));
