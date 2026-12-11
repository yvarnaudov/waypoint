FROM nginx:1.31.1-alpine3.23

COPY ./deploy/nginx/default.conf /etc/nginx/conf.d/default.conf

# Hashed build assets (JS, CSS, fonts, the QR decoder .wasm) are served straight from nginx; the `app` build context is the app image.
COPY --from=app /app/public/build /usr/share/nginx/html/build
