#!/usr/bin/env bash
set -e

# Determine project directory
DIR="$(cd "$(dirname "$0")" && pwd)"
cd "$DIR"

# Detect LAN IP
IP=$(ip -4 addr show scope global 2>/dev/null | grep -vE '(docker|br-|veth|amn|wg|tun|tap)' | grep -oP '(?<=inet\s)\d+(\.\d+){3}' | head -n 1)
if [ -z "$IP" ]; then
    IP=$(ip -4 addr show 2>/dev/null | grep -oP '(?<=inet\s)\d+(\.\d+){3}' | grep -v '^127\.' | grep -v '^172\.' | head -n 1)
fi

# Trim whitespace and fall back to loopback if no LAN IP is detected
IP=$(echo "$IP" | xargs)
if [ -z "$IP" ]; then
    IP="127.0.0.1"
fi

# Check if certificates exist, auto-generate if missing
if [ ! -f "${IP}.pem" ] || [ ! -f "${IP}-key.pem" ]; then
    echo "⚠️  Certificate files for IP '${IP}' (${IP}.pem / ${IP}-key.pem) not found in project root."
    echo "🔐 Generating self-signed SSL certificates for ${IP}..."
    if command -v mkcert >/dev/null 2>&1; then
        mkcert -key-file "${IP}-key.pem" -cert-file "${IP}.pem" "$IP" "localhost" 127.0.0.1 ::1
    elif command -v openssl >/dev/null 2>&1; then
        openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
            -keyout "${IP}-key.pem" -out "${IP}.pem" \
            -subj "/CN=${IP}" \
            -addext "subjectAltName=IP:${IP},IP:127.0.0.1,DNS:localhost" 2>/dev/null
    else
        echo "❌ Error: Neither mkcert nor openssl is installed to generate certificates."
        echo "Please generate '${IP}.pem' and '${IP}-key.pem' manually."
        exit 1
    fi
    echo "✅ Generated ${IP}.pem and ${IP}-key.pem successfully."
fi

# Ensure .env exists
if [ ! -f .env ]; then
    if [ -f .env.example ]; then
        echo "📄 .env file not found. Creating from .env.example..."
        cp .env.example .env
    else
        echo "❌ Error: Neither .env nor .env.example found."
        exit 1
    fi
fi

# Source .env
set -a
[ -f .env ] && . ./.env 2>/dev/null || true
set +a

export DEV_HOST="$IP"

# Persist DEV_HOST so bare `docker compose ...` (down/logs/exec) interpolates the
# same value docker-dev.sh exports; docker-compose.yml fails fast if it is missing.
if grep -qE '^(export )?DEV_HOST=' .env 2>/dev/null; then
    sed -i -E "s/^(export )?DEV_HOST=.*/DEV_HOST=$IP/" .env
else
    echo "DEV_HOST=$IP" >> .env
fi

echo "================================================================="
echo "🚀 Starting Docker Compose Dev Environment"
echo "================================================================="
echo "  🌐 LAN IP / Host:       $DEV_HOST"
echo "  🖥️  Web App URL (HTTPS):  https://$DEV_HOST:8443"
echo "  ⚡ Vite HMR (HTTPS):     https://$DEV_HOST:5173"
echo "  📬 Mailpit UI:           http://$DEV_HOST:8025"
echo "  🗄️  PostgreSQL Port:     $DEV_HOST:5433"
echo "  📦 Redis Port:          $DEV_HOST:6379"
echo "================================================================="
echo ""

# Seeding configuration: prompt for DevDatabaseSeeder when running interactively
SEED_DEV="${SEED_DEV:-false}"
if [[ "$*" == *"--seed-dev"* ]] || [ "${SEED_DEV}" = "1" ] || [ "${SEED_DEV}" = "true" ]; then
    SEED_DEV="true"
    echo "🌱 Запуск с сидированием тестовых данных (DevDatabaseSeeder)..."
elif [ -t 0 ]; then
    read -t 5 -p "Засеять базу тестовыми данными (DevDatabaseSeeder)? [y/N] (автопропуск через 5 сек): " USER_SEED_CHOICE || USER_SEED_CHOICE="n"
    echo ""
    if [[ "$USER_SEED_CHOICE" =~ ^[YyДд]$ ]]; then
        SEED_DEV="true"
        echo "🌱 Будет запущен DevDatabaseSeeder при инициализации контейнера."
    fi
fi
export SEED_DEV

# Auto-detect when the Docker image needs to be rebuilt:
# - explicit BUILD=1 or --build flag
# - image not_alone_app:dev is missing
# - Dockerfile or baked-in docker/* configs changed since last build
BUILD_REASON=""
IMAGE_STAMP="vendor/.docker-image.sha256"
IMAGE_INPUT_HASH=""
if command -v sha256sum >/dev/null 2>&1; then
    IMAGE_INPUT_HASH="$(sha256sum Dockerfile docker/entrypoint.sh docker/supervisord.conf docker/php-fpm-prod.conf docker/nginx-prod.conf 2>/dev/null | sha256sum | awk '{print $1}')"
fi

if [ "${BUILD:-0}" = "1" ] || [[ "$*" == *"--build"* ]]; then
    BUILD_REASON="запрошен вручную (BUILD=1 / --build)"
elif ! docker image inspect not_alone_app:dev >/dev/null 2>&1; then
    BUILD_REASON="образ not_alone_app:dev отсутствует"
elif [ -n "$IMAGE_INPUT_HASH" ] && [ "$(cat "$IMAGE_STAMP" 2>/dev/null)" != "$IMAGE_INPUT_HASH" ]; then
    BUILD_REASON="изменились Dockerfile или конфиги docker/*"
fi

rebuild_image() {
    echo "🐳 Building not_alone_app:dev (${BUILD_REASON})..."
    docker compose build app
    if [ -n "$IMAGE_INPUT_HASH" ]; then
        mkdir -p "$(dirname "$IMAGE_STAMP")"
        printf '%s\n' "$IMAGE_INPUT_HASH" > "$IMAGE_STAMP"
    fi
    BUILD_REASON=""
}

# Keep bind-mounted vendor/ in sync with composer.lock (without slowing down normal starts)
if command -v sha256sum >/dev/null 2>&1 && [ -f composer.lock ]; then
    COMPOSER_LOCK_HASH="$(sha256sum composer.lock | awk '{print $1}')"
    COMPOSER_STAMP="vendor/.composer-lock.sha256"
    if [ ! -f vendor/autoload.php ] || [ ! -f "$COMPOSER_STAMP" ] || [ "$(cat "$COMPOSER_STAMP" 2>/dev/null)" != "$COMPOSER_LOCK_HASH" ]; then
        if [ -n "$BUILD_REASON" ]; then
            rebuild_image
        fi
        echo "📦 Syncing Composer dependencies (vendor/) with composer.lock..."
        docker compose run --rm --no-deps --entrypoint sh app -c \
            "composer install --no-interaction && chown -R $(id -u):$(id -g) /var/www/html/vendor"
        printf '%s\n' "$COMPOSER_LOCK_HASH" > "$COMPOSER_STAMP"
    fi
fi

# Keep bind-mounted node_modules/ in sync with package-lock.json and ensure SSR bundle exists
NEED_FRONTEND_BUILD=0
if command -v npm >/dev/null 2>&1 && [ -f package-lock.json ]; then
    NPM_STAMP="node_modules/.package-lock.sha256"
    NPM_LOCK_HASH=""
    if command -v sha256sum >/dev/null 2>&1; then
        NPM_LOCK_HASH="$(sha256sum package-lock.json | awk '{print $1}')"
    fi
    if [ ! -d node_modules ] || { [ -n "$NPM_LOCK_HASH" ] && [ "$(cat "$NPM_STAMP" 2>/dev/null)" != "$NPM_LOCK_HASH" ]; }; then
        echo "📦 Syncing npm dependencies (node_modules/) with package-lock.json..."
        npm ci
        [ -n "$NPM_LOCK_HASH" ] && printf '%s\n' "$NPM_LOCK_HASH" > "$NPM_STAMP"
        NEED_FRONTEND_BUILD=1
    fi
fi

if [ "$NEED_FRONTEND_BUILD" = "1" ] || [ ! -f bootstrap/ssr/ssr.js ]; then
    if command -v npm >/dev/null 2>&1; then
        echo "🏗️  Building frontend and SSR bundles (npm run build)..."
        npm run build
    fi
fi

# Ensure Vite temp/cache dirs are writable by the host user before Vite starts (avoids EACCES restarts)
if { [ -e node_modules/.vite ] && [ ! -w node_modules/.vite ]; } || { [ -e node_modules/.vite-temp ] && [ ! -w node_modules/.vite-temp ]; }; then
    echo "🔧 Fixing ownership of node_modules/.vite* for Vite..."
    docker compose run --rm --no-deps --entrypoint sh app -c \
        "chown -R $(id -u):$(id -g) /var/www/html/node_modules/.vite /var/www/html/node_modules/.vite-temp 2>/dev/null || true"
fi

# Normalize bind-mount ownership. Containers run artisan/php-fpm roots as uid 0,
# so storage/, bootstrap/cache, public/build, public/hot and vite caches would
# otherwise be created root-owned on the host and block host-side artisan/npm (see AGENTS.md §1.1).
# Runs in the background: `docker compose up` below stays in the foreground.
(
    for _ in $(seq 1 60); do
        if [ "$(docker inspect -f '{{.State.Running}}' not_alone_app 2>/dev/null)" = "true" ]; then
            docker exec -u root not_alone_app sh -c \
                "chown -R $(id -u):$(id -g) \
                    /var/www/html/storage \
                    /var/www/html/bootstrap/cache \
                    /var/www/html/bootstrap/ssr \
                    /var/www/html/public/build \
                    /var/www/html/public/hot \
                    /var/www/html/node_modules/.vite \
                    /var/www/html/node_modules/.vite-temp 2>/dev/null || true; \
                 chmod -R a+rwX /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true"
            break
        fi
        sleep 2
    done
) >/dev/null 2>&1 &

if [ -n "$BUILD_REASON" ]; then
    rebuild_image
fi

docker compose up --remove-orphans
