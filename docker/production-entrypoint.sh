#!/bin/sh
# Production boot: warn about default credentials, migrate, cache, then run the
# image's command. Seeders are never run here: whatever production needs is data
# that a migration inserts.
set -e

RED='\033[1;37;41m'
RESET='\033[0m'

warn_default() {
    printf '%b\n' "${RED}  $1  ${RESET}" >&2
}

weak=""
[ "${DB_PASSWORD:-}" = "secret" ] && weak="$weak DB_PASSWORD"
[ "${PGADMIN_PASSWORD:-}" = "secret" ] && weak="$weak PGADMIN_PASSWORD"
[ "${REVERB_APP_SECRET:-}" = "app-secret" ] && weak="$weak REVERB_APP_SECRET"
[ "${RUSTFS_SECRET_KEY:-}" = "secret123456" ] && weak="$weak RUSTFS_SECRET_KEY"
[ "${APP_DEBUG:-}" = "true" ] && weak="$weak APP_DEBUG=true"

if [ -n "$weak" ]; then
    warn_default "############################################################"
    warn_default "  DEFAULT CREDENTIALS IN USE. CHANGE THEM BEFORE GOING LIVE:"
    for name in $weak; do
        warn_default "    -> $name"
    done
    warn_default "############################################################"
fi

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    # --isolated takes a cache lock, so replicas starting together do not race.
    php artisan migrate --force --isolated
fi

php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan view:cache

exec "$@"
