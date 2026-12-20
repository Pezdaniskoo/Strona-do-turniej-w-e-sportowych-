#!/bin/sh
set -eu

mkdir -p storage/app storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

if [ ! -s storage/app/application.key ]; then
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > storage/app/application.key
fi
export APP_KEY="$(cat storage/app/application.key)"
touch "$DB_DATABASE"

php artisan migrate --force
php artisan db:seed --force
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
