#!/bin/sh
set -e

# Функция ожидания готовности базы данных
wait_for_db() {
    if [ -n "${DB_HOST}" ] && [ "${DB_CONNECTION}" = "pgsql" ]; then
        echo "Waiting for PostgreSQL (${DB_HOST}:${DB_PORT:-5432})..."
        until php -r "
        try {
            new PDO(
                'pgsql:host='.getenv('DB_HOST').';port='.(getenv('DB_PORT') ?: '5432').';dbname='.getenv('DB_DATABASE'),
                getenv('DB_USERNAME'),
                getenv('DB_PASSWORD'),
                [PDO::ATTR_TIMEOUT => 2]
            );
            exit(0);
        } catch (Exception \$e) {
            exit(1);
        }
        " 2>/dev/null; do
            sleep 1
        done
        echo "PostgreSQL is ready!"
    fi
}

# Ensure .env exists
if [ ! -f /var/www/html/.env ] && [ -f /var/www/html/.env.example ]; then
    echo "Creating .env from .env.example..."
    cp /var/www/html/.env.example /var/www/html/.env
fi

# Только web-контейнер запускает миграции и первичную настройку
if [ "${CONTAINER_ROLE}" = "web" ] || [ -z "${CONTAINER_ROLE}" ]; then
    chmod -R a+rwX /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true

    # Ensure APP_KEY is generated
    if [ -f /var/www/html/.env ] && ! grep -q '^APP_KEY=base64:' /var/www/html/.env; then
        echo "Generating application key (APP_KEY)..."
        php artisan key:generate --force
    fi

    # Ensure WebPush VAPID keys are generated
    if [ -f /var/www/html/.env ] && { ! grep -qE '^VAPID_PUBLIC_KEY=.+' /var/www/html/.env || ! grep -qE '^VAPID_PRIVATE_KEY=.+' /var/www/html/.env; }; then
        echo "Generating WebPush VAPID keys..."
        php artisan webpush:vapid --force
    fi

    wait_for_db
    php artisan migrate --force
    if [ "${SEED_DEV}" = "true" ]; then
        echo "Running dev database seeders (DevDatabaseSeeder)..."
        php artisan db:seed --class=DevDatabaseSeeder --force
    elif [ "${RUN_SEEDERS}" = "true" ] || ! php artisan tinker --execute="exit(\App\Models\User::exists() ? 0 : 1);" 2>/dev/null; then
        echo "Running database seeders..."
        php artisan db:seed --force
    else
        echo "Skipping database seeders (database already initialized)."
    fi
    if [ "${APP_ENV}" = "local" ]; then
        php artisan config:clear
        php artisan route:clear
        php artisan view:clear
    else
        php artisan config:cache
        php artisan route:cache
        php artisan view:cache
    fi
    php artisan storage:link 2>/dev/null || true
    exec supervisord -c /etc/supervisor/supervisord.conf
fi

if [ "${CONTAINER_ROLE}" = "worker" ]; then
    wait_for_db
    if [ "${APP_ENV}" = "local" ]; then
        exec php artisan queue:listen --tries=3
    else
        exec php artisan queue:work --sleep=3 --tries=3 --max-time=3600
    fi
fi

if [ "${CONTAINER_ROLE}" = "scheduler" ]; then
    wait_for_db
    exec php artisan schedule:work
fi

if [ "${CONTAINER_ROLE}" = "reverb" ]; then
    wait_for_db
    exec php artisan reverb:start --host=0.0.0.0 --port=8080
fi

exec "$@"

