#!/bin/sh
# Runs after every successful deploy (FlyNode "post-deploy command"). Safe to repeat.
set -e
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link --force || true
php artisan optimize:clear
# Cache config, routes, events and views for faster responses (each request otherwise rebuilds them).
# If caching ever fails, clear again so the site still runs uncached.
php artisan optimize || php artisan optimize:clear
