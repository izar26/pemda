#!/usr/bin/env bash
set -eu
cd "$(dirname "$0")/../.."
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL='' APP_CONFIG_CACHE="$tmp/config.php"
for model in TujuanPenilaian SasaranPenilaian IndikatorPenilaian; do
  source_file="app/Models/Perencanaan/$model.php"
  sed '/query->where(.*periode_penilaian_id.*filters/d' "$source_file" > "$tmp/mutant.php"
  if cmp -s "$source_file" "$tmp/mutant.php"; then
    echo "Filter tidak ditemukan pada $model" >&2
    exit 1
  fi
  echo "<?php require 'vendor/autoload.php'; require __DIR__.'/mutant.php';" > "$tmp/bootstrap.php"
  if php vendor/bin/phpunit --bootstrap "$tmp/bootstrap.php" --filter=test_annual_lists_match_exact_year_and_operator tests/Feature/Perencanaan/AnnualIsolationTest.php > "$tmp/log" 2>&1; then
    echo "Kebocoran $model tidak terdeteksi" >&2
    exit 1
  fi
  if ! grep -q 'Failed to assert that the response count matched the expected' "$tmp/log"; then
    cat "$tmp/log"
    exit 1
  fi
  echo "PASS Kebocoran $model terdeteksi"
done
