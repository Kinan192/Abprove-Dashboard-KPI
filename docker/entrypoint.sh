#!/bin/sh
# Dijalankan setiap container start: menyusun .env dari Environment Dokploy, menyiapkan storage,
# menunggu database, menjalankan migrasi, lalu menyalakan semua proses lewat supervisord.
set -eu
cd /var/www/html

for name in APP_KEY APP_URL DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD BETTER_AUTH_SECRET; do
    eval "value=\${$name:-}"
    if [ -z "$value" ]; then
        echo "Variabel $name wajib diisi di Dokploy > Environment." >&2
        exit 1
    fi
done
if [ "${#BETTER_AUTH_SECRET}" -lt 32 ]; then
    echo "BETTER_AUTH_SECRET minimal 32 karakter (buat dengan: openssl rand -hex 32)." >&2
    exit 1
fi

# Laravel (php-fpm tidak meneruskan variabel lingkungan) dan server login sama-sama membaca .env ini;
# keduanya juga membandingkan sidik jari file ini, jadi .env selalu disusun ulang dari Environment.
export DB_CONNECTION="${DB_CONNECTION:-mysql}"
export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export CACHE_STORE="${CACHE_STORE:-file}"
export SESSION_DRIVER="${SESSION_DRIVER:-file}"
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}"
export BETTER_AUTH_INTERNAL_URL="${BETTER_AUTH_INTERNAL_URL:-http://127.0.0.1:3031}"
export BETTER_AUTH_PORT="${BETTER_AUTH_PORT:-3031}"
env | grep -E '^(APP|DB|MAIL|SESSION|CACHE|QUEUE|LOG|BETTER_AUTH|FILESYSTEM)_[A-Z0-9_]*=' | sort | while IFS= read -r line; do
    key=${line%%=*}
    value=$(printf '%s' "${line#*=}" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' -e 's/\$/\\$/g')
    printf '%s="%s"\n' "$key" "$value"
done > .env
chown www-data:www-data .env
chmod 640 .env

mkdir -p storage/app/private storage/framework/cache storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

as_app() { su -s /bin/sh www-data -c "$*"; }

echo "Menunggu database ${DB_HOST}:${DB_PORT:-3306}..."
tries=0
until php -r '
    try {
        new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306).";dbname=".getenv("DB_DATABASE"),
            getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 3]);
    } catch (Throwable $e) { fwrite(STDERR, $e->getMessage().PHP_EOL); exit(1); }
'; do
    tries=$((tries + 1))
    if [ "$tries" -ge 30 ]; then
        echo "Database tidak bisa dihubungi. Periksa DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD." >&2
        exit 1
    fi
    sleep 2
done

rm -f bootstrap/cache/config.php bootstrap/cache/routes-*.php bootstrap/cache/events.php
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    as_app "php artisan migrate --force"
fi
as_app "php artisan optimize:clear" >/dev/null
as_app "php artisan optimize"

exec supervisord -c /etc/supervisord.conf
