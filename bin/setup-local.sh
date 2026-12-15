#!/usr/bin/env bash
# One-time local setup: a non-superuser database role, a new database, .env, tables and demo data.
# Safe to run again. Existing databases are never dropped.
set -euo pipefail
cd "$(dirname "$0")/.."

HOST="${PGHOST:-127.0.0.1}"; PORT="${PGPORT:-5432}"; DB=erp_saas; ROLE=erp_app
PASSWORD="$(openssl rand -hex 16)"
admin() { psql -h "$HOST" -p "$PORT" -d postgres -v ON_ERROR_STOP=1 -qtA "$@"; }

[ -f .env ] || { cp .env.example .env; php artisan key:generate; }
[ -f .env.backup ] || cp .env .env.backup

verb=CREATE
[ "$(admin -c "select 1 from pg_roles where rolname='$ROLE'")" = 1 ] && verb=ALTER
echo "$verb ROLE $ROLE LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD '$PASSWORD';" | admin
[ "$(admin -c "select 1 from pg_database where datname='$DB'")" = 1 ] || admin -c "CREATE DATABASE $DB OWNER $ROLE"

set_env() {
    KEY="$1" VALUE="$2" perl -pi -e 's/^#?\s*\Q$ENV{KEY}\E=.*/$ENV{KEY}=$ENV{VALUE}/' .env
    grep -q "^$1=" .env || printf '\n%s=%s\n' "$1" "$2" >> .env
}
set_env DB_CONNECTION pgsql
set_env DB_HOST "$HOST"
set_env DB_PORT "$PORT"
set_env DB_DATABASE "$DB"
set_env DB_USERNAME "$ROLE"
set_env DB_PASSWORD "$PASSWORD"

php artisan config:clear >/dev/null
php artisan migrate --force
users="$(PGPASSWORD="$PASSWORD" psql -h "$HOST" -p "$PORT" -U "$ROLE" -d "$DB" -qtAc 'select count(*) from users')"
[ "$users" != 0 ] || php artisan db:seed --force

echo
echo "Ready. Start the app with:  php artisan serve"
echo "Then open http://127.0.0.1:8000 (your previous .env is saved as .env.backup)"
