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

# Trim whitespace
IP=$(echo "$IP" | xargs)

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

# Auto-update browserslist compatibility database if npx is installed
if command -v npx >/dev/null 2>&1; then
    echo "🔄 Checking and updating browserslist database..."
    npx --yes update-browserslist-db@latest >/dev/null 2>&1 || true
fi

# Run Docker Compose (build conditionally if BUILD=1 or --build argument is passed)
BUILD_FLAG=""
if [ "${BUILD:-0}" = "1" ] || [[ "$*" == *"--build"* ]]; then
    BUILD_FLAG="--build"
fi

# Ensure WebPush VAPID keys exist in .env before starting containers
if ! grep -qE '^VAPID_PUBLIC_KEY=.+' .env 2>/dev/null || ! grep -qE '^VAPID_PRIVATE_KEY=.+' .env 2>/dev/null; then
    if docker image inspect not_alone_app:dev >/dev/null 2>&1; then
        echo "🔑 Generating WebPush VAPID keys..."
        docker compose run --rm --no-deps --entrypoint php app artisan webpush:vapid --force >/dev/null 2>&1 || true
        set -a
        [ -f .env ] && . ./.env 2>/dev/null || true
        set +a
    fi
fi

# Normalize bind-mount ownership. Containers run artisan/php-fpm roots as uid 0,
# so storage/, bootstrap/cache, public/build and public/hot would otherwise be
# created root-owned on the host and block host-side artisan/npm (see AGENTS.md §1.1).
# Runs in the background: `docker compose up` below stays in the foreground.
(
    for _ in $(seq 1 60); do
        if [ "$(docker inspect -f '{{.State.Running}}' not_alone_app 2>/dev/null)" = "true" ]; then
            if ! grep -qE '^VAPID_PUBLIC_KEY=.+' .env 2>/dev/null || ! grep -qE '^VAPID_PRIVATE_KEY=.+' .env 2>/dev/null; then
                docker exec not_alone_app php artisan webpush:vapid --force >/dev/null 2>&1 || true
            fi
            docker exec -u root not_alone_app chown -R "$(id -u):$(id -g)" \
                /var/www/html/storage \
                /var/www/html/bootstrap/cache \
                /var/www/html/bootstrap/ssr \
                /var/www/html/public/build \
                /var/www/html/public/hot 2>/dev/null || true
            break
        fi
        sleep 2
    done
) >/dev/null 2>&1 &

docker compose up $BUILD_FLAG --remove-orphans
