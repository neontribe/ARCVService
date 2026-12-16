# Styling

## Service

- Service styling is in `resources/assets/sass/app.scss`
- `npm run watch` watches the Vite JavaScript, Service Sass, and datepicker Sass inputs
- `npm run build` compiles the assets for deployment
- `npm run dev` creates unminified Service and datepicker assets with source maps for development
- Vite writes Service CSS to `public/css/app.css` and datepicker CSS to `public/store/css/datepicker.css`; see `docs/JS_UPGRADE.md` for the JavaScript build and dependency notes

## Store

- Store styling is in `public/store/css/main.css`
- Store styling is static; run `npm run dev` when a non-minified Service build is needed during development.
