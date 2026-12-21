#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL=''
export VITE_API_BASE_URL=/api VITE_TURNSTILE_SITE_KEY=''
export APP_KEY="base64:$(openssl rand -base64 32)"
run_dir=$(mktemp -d)
trap 'rm -rf "$run_dir"' EXIT
export APP_CONFIG_CACHE="$run_dir/config.php"
mkdir -p annual-results
(
  cd ../backend
  php artisan test --filter=Annual
  bash tests/Annual/mutation.sh
) | tee annual-results/backend.log
npm run test:monitoring
npm run build
node annual/check.mjs
