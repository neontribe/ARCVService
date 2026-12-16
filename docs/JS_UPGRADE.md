# JavaScript dependencies and upgrade path

## Current usage and build

- The Service loads `public/js/app.js` synchronously in the page head. Blade inline scripts rely on the global `window.$` / `window.jQuery`, so the bundle must remain a classic IIFE rather than an ES module.
- The application bundle installs jQuery UI datepicker and the Bootstrap 3 collapse/dropdown plugins. Bootstrap 3 JavaScript requires jQuery 3; the project currently uses jQuery 3.8.0. Replace the Bootstrap plugins before considering jQuery 4.
- Sass sources are `resources/assets/sass/app.scss` and `datepicker.scss`. Their compiled paths remain `public/css/app.css` and `public/store/css/datepicker.css`.
- `build.mjs` runs both Vite builds with shared settings. `npm run build` creates production assets, `npm run dev` creates unminified assets with source maps, and `npm run watch` rebuilds both targets when their sources change.
- Generated assets are placed below `public/build/assets`; Vite does not empty `public/`, which also contains static application files. The build script removes only generated Vite output and known stale Mix artifacts before building. JavaScript and stylesheet URLs keep their existing paths and receive a `?v=<file modification time>` query so browsers fetch changed files after deployment.
- `package.json` requires Node 26.15 or newer, `.npmrc` enforces the engine requirement, `.nvmrc` selects `lts/lithium`, and `.node-version` pins Node 26.15.0. Production builds silence Sass dependency deprecation warnings; `dev` and `watch` leave them visible.
- Source maps are emitted for development builds only. The classic IIFE script tag remains synchronous so inline Blade scripts can use the global jQuery.

## Keep for now

- `bootstrap-sass` 3.4.3 remains intentionally pinned to preserve Bootstrap 3 styling and markup.
- jQuery UI 1.14.2 remains for datepicker fallback support; its stylesheet includes only the core, datepicker, and theme CSS rather than the full theme bundle. Confirm supported browsers and date-entry behavior before removing it.

## Remaining upgrade work

- Replace Bootstrap 3 with a maintained Bootstrap release only as a separate UI migration; audit templates, custom Sass, and collapse/dropdown behavior first.
- Reassess the datepicker and whether its jQuery dependency can be removed after browser requirements are confirmed.
- `moment-2.30.1.min.js` and the legacy store scripts under `public/store/js/` are static files rather than part of this Vite build. Audit their use and upgrade or replace them separately.
- DataTables 1.13 is loaded from a CDN. Pin and upgrade it through the relevant template/CDN integration rather than this npm bundle.
- The old browserslist included IE 11. Vite targets modern browsers; IE 11 support is not part of this build and should be confirmed with product requirements.

For package maintenance, `npm outdated` lists installed packages with newer versions, `npm view <package> version` reports the latest registry version, and `npm view <package> versions` lists published versions. Review compatibility before updating packages, then regenerate `package-lock.json` and run `npm run build`.

