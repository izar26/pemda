#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL=''
export APP_KEY="base64:$(openssl rand -base64 32)"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export APP_CONFIG_CACHE="$tmp/config.php"
(
  cd ../backend
  php artisan test --filter='KejadianRisikoTest|PemantauanPengendalianTest|ProgresOpdTest|SequentialFormPrerequisiteTest'
  resolver=app/Services/Risiko/Monitoring/MonitoringContextResolver.php
  for rule in year approval deadline; do
    case "$rule" in
      year) change='s/tahun_penilaian - 1/tahun_penilaian - 2/' ;;
      approval) change='/abort_unless(.*isApproved()/d' ;;
      deadline) change="s/<= .*monitoring_tanggal_akhir => 'OPEN'/<= '2099-01-01' => 'OPEN'/" ;;
    esac
    sed "$change" "$resolver" >"$tmp/mutant.php"
    if cmp -s "$resolver" "$tmp/mutant.php"; then echo "Aturan tidak ditemukan $rule"; exit 1; fi
    echo "<?php require 'vendor/autoload.php'; require __DIR__.'/mutant.php';" >"$tmp/bootstrap.php"
    if php vendor/bin/phpunit --log-junit "$tmp/$rule.xml" --bootstrap "$tmp/bootstrap.php" --filter='test_monitoring_context_enforces|test_writing_kejadian_risiko_is_forbidden' tests/Feature/Risiko/KejadianRisikoTest.php >"$tmp/log" 2>&1; then
      echo "Perubahan aturan $rule tidak terdeteksi"; exit 1
    fi
    grep -q '<failure ' "$tmp/$rule.xml" || { cat "$tmp/log"; exit 1; }
    echo "PASS Perubahan aturan $rule terdeteksi"
  done
)
npm test -- src/features/pemantauan src/features/risiko/kejadian-risiko src/features/progres-opd src/features/roles/components/matrix/period-permissions.test.ts --maxWorkers=2
