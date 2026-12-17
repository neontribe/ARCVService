import { rmSync } from 'node:fs';
import { resolve } from 'node:path';
import { build } from 'vite';

// Parse command line flags: --minify [false], --sourcemap, --watch
const args = process.argv.slice(2);
const minifyIndex = args.indexOf('--minify');
const minify = minifyIndex === -1 || args[minifyIndex + 1] !== 'false';
const sourcemap = args.includes('--sourcemap');
const watch = args.includes('--watch');

// Remove old build artefacts
for (const path of [
    'public/build',
    'public/css/app.css.map',
    'public/js/app.js.map',
    'public/store/css/datepicker.css.map',
]) {
    rmSync(resolve(path), { recursive: true, force: true });
}

// Silence Sass dependency and deprecation warnings for minified (production) builds
// This is a problem with old Bootstrap, we should remember for future dev work.
const sassOptions = minify
    ? {
        quietDeps: true,
        silenceDeprecations: ['import', 'global-builtin', 'color-functions'],
    }
    : {};

// Emit CSS to a fixed path; all other assets get hashed names under build/assets
const assetFileNames = (cssPath) => (asset) => (
    asset.names?.some((name) => name.endsWith('.css'))
        ? cssPath
        : 'build/assets/[name]-[hash][extname]'
);

// Build an inline Vite config for a single entry point, outputting into public/
const makeConfig = (input, cssPath, isAppBundle) => ({
    configFile: false,
    base: '/',
    publicDir: false,
    css: {
        preprocessorOptions: {
            scss: sassOptions,
        },
    },
    build: {
        outDir: 'public',
        emptyOutDir: false,
        copyPublicDir: false,
        // Emit app CSS as a file with the "iife" format - Vite would otherwise inline it into the JS
        ...(isAppBundle ? { cssCodeSplit: false } : {}),
        minify,
        sourcemap,
        ...(watch ? { watch: {} } : {}),
        rollupOptions: {
            input,
            output: {
                ...(isAppBundle ? { format: 'iife', entryFileNames: 'js/app.js' } : {}),
                assetFileNames: assetFileNames(cssPath),
            },
        },
    },
});

// Run the builds: the main app bundle (JS + CSS), then the store datepicker stylesheet
await build(makeConfig('resources/assets/js/app.js', 'css/app.css', true));
await build(makeConfig('resources/assets/sass/datepicker.scss', 'store/css/datepicker.css', false));
