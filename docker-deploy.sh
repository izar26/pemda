#!/usr/bin/env bash
set -euo pipefail

echo "=========================================================="
echo " Starting Docker Deployment for Pemda (pentest2)"
echo "=========================================================="

# 1. Install Docker & Docker Compose if not yet installed
if ! command -v docker &> /dev/null; then
    echo "[1/7] Installing Docker & Docker Compose plugin..."
    sudo apt-get update -y
    sudo apt-get install -y docker.io docker-compose-v2 curl git
    sudo systemctl enable --now docker
    sudo usermod -aG docker "$USER" || true
    echo "Docker installed successfully."
else
    echo "[1/7] Docker already installed: $(docker --version)"
fi

# 2. Prepare Environment File
echo "[2/7] Configuring environment..."
if [ ! -f .env.docker ]; then
    cp .env.docker.example .env.docker
    echo "Created .env.docker from example."
fi

# Preserve existing APP_KEY from backend/.env if .env.docker still has an empty APP_KEY
if [ -f backend/.env ] && grep -q "^APP_KEY=base64:" backend/.env && ! grep -q "^APP_KEY=base64:" .env.docker; then
    EXISTING_KEY=$(grep "^APP_KEY=base64:" backend/.env | head -n1)
    sed -i "s|^APP_KEY=.*|${EXISTING_KEY}|" .env.docker
    echo "Preserved existing APP_KEY into .env.docker."
fi

# Sync to root .env (Docker Compose variables) and backend/.env (Laravel Dotenv)
cp -f .env.docker .env
cp -f .env.docker backend/.env

DB_USER_VAL=$(grep -E '^DB_USERNAME=' .env.docker | cut -d '=' -f2- | tr -d '"' | tr -d "'" || true)
DB_NAME_VAL=$(grep -E '^DB_DATABASE=' .env.docker | cut -d '=' -f2- | tr -d '"' | tr -d "'" || true)
DB_USER_VAL="${DB_USER_VAL:-pemda_user}"
DB_NAME_VAL="${DB_NAME_VAL:-pemda}"

# Ensure storage directories exist with proper write permissions
mkdir -p backend/storage/framework/{sessions,views,cache}
mkdir -p backend/storage/logs
mkdir -p backend/storage/app/{public,exports,backups}
mkdir -p backend/bootstrap/cache
chmod -R 777 backend/storage backend/bootstrap/cache

# 3. Build & Run Containers
echo "[3/7] Building and starting Docker containers..."
sudo docker compose build
sudo docker compose up -d

echo "Waiting for PostgreSQL to be ready..."
until sudo docker compose exec -T postgres pg_isready -U "$DB_USER_VAL" -d "$DB_NAME_VAL" &> /dev/null; do
    sleep 2
done
echo "PostgreSQL is ready!"

# 4. Install PHP Dependencies inside container
echo "[4/7] Installing production dependencies via Composer..."
sudo docker compose exec -T backend composer install --no-dev --optimize-autoloader --no-interaction

# 5. Pre-deploy Database Snapshot
echo "[5/7] Creating pre-migration database backup..."
BACKUP_FILE="backend/storage/app/backups/pre_deploy_$(date +%Y%m%d_%H%M%S).sql.gz"
if sudo docker compose exec -T postgres pg_dump -U "$DB_USER_VAL" "$DB_NAME_VAL" | gzip > "$BACKUP_FILE"; then
    echo "Backup saved: $BACKUP_FILE"
    ls -1t backend/storage/app/backups/pre_deploy_*.sql.gz 2>/dev/null | tail -n +6 | xargs -r rm -f
else
    echo "Warning: Pre-deploy backup skipped or failed, continuing..."
    rm -f "$BACKUP_FILE"
fi

# 6. Execute Laravel Setup
echo "[6/7] Running migrations, optimizations, and reloading workers..."
KEY_GENERATED=false
if ! grep -q "^APP_KEY=base64:" backend/.env; then
    sudo docker compose exec -T backend php artisan key:generate --force
    cp -f backend/.env .env.docker
    cp -f backend/.env .env
    KEY_GENERATED=true
    echo "Synced generated APP_KEY back to .env.docker and .env."
fi

sudo docker compose exec -T backend php artisan storage:link || true
sudo docker compose exec -T backend php artisan migrate --force

# Run seeders only if explicitly requested (e.g., ./docker-deploy.sh --seed)
if [ "${1:-}" = "--seed" ]; then
    echo "Running database seeders as requested..."
    sudo docker compose exec -T backend php artisan db:seed --force
fi

sudo docker compose exec -T backend php artisan optimize

# Fix directory ownership and permissions before restarting www-data workers
sudo docker compose exec -T backend chown -R www-data:www-data storage bootstrap/cache
sudo docker compose exec -T backend chmod -R 775 storage bootstrap/cache

# Reload workers so newly pulled PHP code and config are loaded into memory
sudo docker compose exec -T backend php artisan queue:restart || true
if [ "$KEY_GENERATED" = true ]; then
    sudo docker compose restart backend queue cron
else
    sudo docker compose restart queue cron
fi

# 7. Verification
echo "[7/7] Verifying containers and service health..."
sudo docker compose ps

echo "Pinging API endpoint..."
curl -sS -I http://localhost/api/ping || true

echo "=========================================================="
echo " Deployment Complete! "
echo " Portal: https://pentest2.cianjurkab.go.id"
echo "=========================================================="
