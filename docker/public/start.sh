#!/bin/sh
set -eu
umask 077
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/app/private
if [ ! -s storage/app/application.key ]; then
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > storage/app/application.key
fi
export APP_KEY="$(cat storage/app/application.key)"
touch "$DB_DATABASE"
php artisan migrate --force --no-interaction
# File rate limits expire on read, so also prune abandoned keys.
(while sleep 900; do find storage/framework/cache/data -type f -mmin +65 -delete; done) &
exec php-fpm -F
