#!/usr/bin/env sh

# Start everything: the web app, MySQL, Mailpit, and inside the app container (supervisord) the queue worker, Reverb,
# the scheduler and the Vite dev server. Rebuilds the image when docker/8.5 changed.
./vendor/bin/sail up -d --build

# Install php dependencies
./vendor/bin/sail composer install

# Follow the logs until Ctrl-C, then stop all services.
trap './vendor/bin/sail down; exit 0' INT TERM
./vendor/bin/sail logs -f laravel.test
./vendor/bin/sail down
