#!/usr/bin/env bash
set -euo pipefail

if [ ! -f .env.docker ]; then
    echo "Error: .env.docker not found. Run this script from the project root (/var/www/pemda)."
    exit 1
fi

DB_USER_VAL=$(grep -E '^DB_USERNAME=' .env.docker | cut -d '=' -f2- | tr -d '"' | tr -d "'" || true)
DB_NAME_VAL=$(grep -E '^DB_DATABASE=' .env.docker | cut -d '=' -f2- | tr -d '"' | tr -d "'" || true)
DB_USER_VAL="${DB_USER_VAL:-pemda_user}"
DB_NAME_VAL="${DB_NAME_VAL:-pemda}"

mkdir -p backend/storage/app/backups
BACKUP_FILE="backend/storage/app/backups/manual_$(date +%Y%m%d_%H%M%S).sql.gz"

echo "Creating manual PostgreSQL backup for database '$DB_NAME_VAL'..."
sudo docker compose exec -T postgres pg_dump -U "$DB_USER_VAL" "$DB_NAME_VAL" | gzip > "$BACKUP_FILE"
echo "Backup saved: $BACKUP_FILE"
ls -lh "$BACKUP_FILE"
