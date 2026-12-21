#!/usr/bin/env bash
# Container start: prepare config, migrate, then serve. A failed migration stops the deploy, so a bad release never serves.
set -euo pipefail
cd /var/www/html

# Render's generated secret is plain base64; Laravel wants the "base64:" prefix.
case "${APP_KEY:-}" in
  "") echo "APP_KEY is not set" >&2; exit 1 ;;
  base64:*) ;;
  *) export APP_KEY="base64:${APP_KEY}" ;;
esac

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
php artisan platform:bootstrap

# Runs the scheduled jobs (sending e-invoices to ZATCA every five minutes) inside this container; no separate worker needed.
php artisan schedule:work >/dev/null 2>&1 &

exec apache2-foreground
