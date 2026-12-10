# JavaScript dependencies and upgrade path

## Current usage and build

- The Service loads `public/js/app.js` synchronously in the page head. Blade inline scripts rely on the global `window.$` / `window.jQuery`, so the bundle must remain a classic IIFE rather than an ES module.
- The application bundle installs jQuery UI datepicker and the Bootstrap 3 collapse/dropdown plugins. Bootstrap 3 JavaScript requires jQuery 3; keep jQuery at 3.7.x until Bootstrap is replaced.
- Sass sources are `resources/assets/sass/app.scss` and `datepicker.scss`. Their compiled paths remain `public/css/app.css` and `public/store/css/datepicker.css`.
- Vite builds the app bundle and app stylesheet together, then builds the datepicker stylesheet separately. `npm run build` is used by deployment scripts after `npm ci`; `npm run watch` watches both builds.
- Generated assets are placed below `public/build/assets`; Vite does not empty `public/`, which also contains static application files. `npm run clean` removes only `public/build` before a build to prevent stale hashed assets. `package.json` requires Node 22.12 or newer, and `.npmrc` enforces that requirement; use the Node version selected by `.nvmrc`.

## Keep for now

- `bootstrap-sass` 3.4.3 remains intentionally pinned to preserve Bootstrap 3 styling and markup.
- jQuery remains 3.7.1 because Bootstrap 3's JavaScript is not compatible with jQuery 4.
- `jquery-ui` 1.14.2 is used for datepicker fallback support. Confirm supported browsers and date-entry behavior before removing it.

## Remaining upgrade work

- Replace Bootstrap 3 with a maintained Bootstrap release only as a separate UI migration; audit templates, custom Sass, and collapse/dropdown behavior first.
- Reassess the datepicker and whether its jQuery dependency can be removed after browser requirements are confirmed.
- `moment-2.30.1.min.js` and the legacy store scripts under `public/store/js/` are static files rather than part of this Vite build. Audit their use and upgrade or replace them separately.
- DataTables 1.13 is loaded from a CDN. Pin and upgrade it through the relevant template/CDN integration rather than this npm bundle.
- The old browserslist included IE 11. Vite targets modern browsers; IE 11 support is not part of this build and should be confirmed with product requirements.

For package maintenance, `npm outdated` lists installed packages with newer versions, `npm view <package> version` reports the latest registry version, and `npm view <package> versions` lists published versions. Review compatibility before updating packages, then regenerate `package-lock.json` and run `npm run build`.

