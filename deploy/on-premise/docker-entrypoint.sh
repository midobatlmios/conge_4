#!/bin/sh
# Prepares the caches with this server's settings, then runs the command
# (php-fpm, the scheduler, or a php artisan command). Never migrates: install.sh,
# update.sh and restore.sh do, once, after a backup.
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY est vide : lancez install.sh, ou reprenez celle de votre sauvegarde." >&2
    exit 1
fi

php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan view:cache --quiet

exec "$@"
