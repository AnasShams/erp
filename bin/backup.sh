#!/usr/bin/env bash
# Dumps the app database to a timestamped file and proves the dump can be restored.
# Usage: bin/backup.sh [output-dir]      (reads DB_* from .env; set BACKUP_KEEP=14 to change retention)
set -euo pipefail
cd "$(dirname "$0")/.."

# An exported DB_* variable wins over .env, so CI or a one-off run can point elsewhere.
env_get() { local v="${!1:-}"; [ -n "$v" ] && { echo "$v"; return; }; grep -E "^$1=" .env | head -1 | cut -d= -f2- | tr -d '"'; }
# The app role cannot dump: row-level security would hide every company'"'"'s rows from it. Use a separate
# backup role: CREATE ROLE erp_backup LOGIN BYPASSRLS CREATEDB PASSWORD '...'; GRANT pg_read_all_data TO erp_backup;
export PGHOST="$(env_get DB_HOST)" PGPORT="$(env_get DB_PORT)" PGUSER="$(env_get BACKUP_DB_USERNAME)" PGPASSWORD="$(env_get BACKUP_DB_PASSWORD)"
[ -n "$PGUSER" ] || { echo "Set BACKUP_DB_USERNAME and BACKUP_DB_PASSWORD (a BYPASSRLS role, see comment above)."; exit 1; }
DB="$(env_get DB_DATABASE)"
OUT="${1:-storage/backups}"
mkdir -p "$OUT"
FILE="$OUT/${DB}-$(date +%Y%m%d-%H%M%S).dump"

trap 'rm -f "$FILE"' ERR   # never leave a half-written dump looking like a backup
pg_dump --format=custom --no-owner --file "$FILE" "$DB"
pg_restore --list "$FILE" > /dev/null   # fails if the file is unreadable

# Restore drill: load into a throwaway database and compare row counts. Needs CREATEDB rights.
SCRATCH="${DB}_restore_check"
dropdb --if-exists "$SCRATCH"; createdb "$SCRATCH"
pg_restore --no-owner --dbname "$SCRATCH" "$FILE"
for t in users companies journal_entries invoices; do
  a=$(psql -Atc "select count(*) from $t" "$DB"); b=$(psql -Atc "select count(*) from $t" "$SCRATCH")
  [ "$a" = "$b" ] || { echo "RESTORE CHECK FAILED on $t: $a vs $b"; dropdb "$SCRATCH"; exit 1; }
done
dropdb "$SCRATCH"

trap - ERR
ls -1t "$OUT"/*.dump | tail -n +"$(( ${BACKUP_KEEP:-14} + 1 ))" | xargs -r rm --
echo "Backup OK: $FILE (restore verified)"
# shortcut: backups stay on this machine; copy them off-site (S3, another host) before real customers.
