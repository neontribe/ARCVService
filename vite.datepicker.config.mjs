import { defineConfig } from 'vite';

// Builds the Store datepicker stylesheet to public/store/css/datepicker.css.
export default defineConfig(({ mode }) => ({
    base: '/',
    publicDir: false,
    build: {
        outDir: 'public',
        emptyOutDir: false,
        copyPublicDir: false,
        minify: mode !== 'development',
        rollupOptions: {
            input: 'resources/assets/sass/datepicker.scss',
            output: {
                assetFileNames: (asset) => (
                    asset.names?.some((name) => name.endsWith('.css'))
                        ? 'store/css/datepicker.css'
                        : 'build/assets/[name]-[hash][extname]'
                ),
            },
        },
    },
}));
