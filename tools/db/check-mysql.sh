#!/usr/bin/env bash
# Runs the database checks against a MySQL 8 (or MariaDB) server you provide, in a NEW throwaway database it creates and drops itself.
# The shop's database is never touched.
#
#   MYSQL_HOST=127.0.0.1 MYSQL_PORT=3306 MYSQL_USER=checker MYSQL_PWD='...' tools/db/check-mysql.sh [--no-tests]
#
# A speed test (22,000 medicines under 300 ms) can miss on a slow or busy server: run it again alone before reading anything into it.
#
# The account needs: CREATE, DROP and everything else on databases named pharmaflow_ci_% (and TRIGGER). PHP and Composer packages (with dev
# packages, for the tests) must be installed in api/. PHP=... and MYSQL_BIN=... / MYSQLDUMP_BIN=... pick the programs.
#
# Checks: server version and trigger setting; migrate; roll everything back; migrate again; the two append-only triggers exist; the full test
# suite on this server (skip with --no-tests); a backup made with mysqldump restores (backup:verify). Prints PASS or FAIL.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
API="$ROOT/api"
PHP="${PHP:-php}"
MYSQL_BIN="${MYSQL_BIN:-mysql}"
MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-mysqldump}"
HOST="${MYSQL_HOST:-127.0.0.1}"
PORT="${MYSQL_PORT:-3306}"
USER_NAME="${MYSQL_USER:?set MYSQL_USER (and MYSQL_PWD)}"
export MYSQL_PWD="${MYSQL_PWD:-}"
DB="pharmaflow_ci_$(date +%s)_$$_demo"   # ends in _demo so the demo-mode tests (which refuse any other name) run too
WORK="$(mktemp -d)"
TESTS=1
[ "${1:-}" = "--no-tests" ] && TESTS=0

sql() { "$MYSQL_BIN" --protocol=tcp --host="$HOST" --port="$PORT" --user="$USER_NAME" --batch --skip-column-names -e "$1" "${2:-}"; }
cleanup() {
  case "$DB" in pharmaflow_ci_*) sql "DROP DATABASE IF EXISTS \`$DB\`" >/dev/null 2>&1 || echo "WARNING: could not drop $DB, drop it yourself" ;; esac
  rm -rf "$WORK"
  rm -f "$API"/.phpunit.mysql-$$.xml
}
fail() { echo "FAIL: $1"; exit 1; }

version="$(sql 'SELECT VERSION()')" || fail "cannot connect to $HOST:$PORT as $USER_NAME"
echo "Server: $version"
case "$version" in
  8.*) ;;
  *) echo "Note: this is not MySQL 8 (MariaDB or another version): a PASS here does not prove MySQL 8." ;;
esac
log_bin="$(sql 'SELECT @@log_bin' 2>/dev/null || echo '?')"
trust="$(sql 'SELECT @@log_bin_trust_function_creators' 2>/dev/null || echo '?')"
echo "Binary log: $log_bin, log_bin_trust_function_creators: $trust"

exists="$(sql "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '$DB'")"
[ "$exists" = "0" ] || fail "$DB already exists"
sql "CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || fail "cannot create a throwaway database"
trap cleanup EXIT

export APP_ENV=testing DB_CONNECTION=mysql DB_HOST="$HOST" DB_PORT="$PORT" DB_DATABASE="$DB" DB_USERNAME="$USER_NAME" DB_PASSWORD="$MYSQL_PWD" CACHE_STORE=array QUEUE_CONNECTION=sync MAIL_MAILER=array
cd "$API"

echo "== migrate, roll everything back, migrate again"
"$PHP" artisan migrate --force --no-ansi >"$WORK/migrate.log" 2>&1 || { tail -30 "$WORK/migrate.log"; fail "migrate"; }
"$PHP" artisan migrate:reset --force --no-ansi >"$WORK/reset.log" 2>&1 || { tail -30 "$WORK/reset.log"; fail "rolling back"; }
"$PHP" artisan migrate --force --no-ansi >"$WORK/migrate2.log" 2>&1 || { tail -30 "$WORK/migrate2.log"; fail "second migrate"; }

triggers="$(sql "SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = '$DB' AND event_object_table = 'controlled_drug_register'")"
[ "$triggers" = "2" ] || fail "the controlled drug register has $triggers triggers instead of 2"
echo "append-only triggers: 2"

if [ "$TESTS" = 1 ]; then
  echo "== full test suite on this server (several minutes)"
  # phpunit.xml FORCES sqlite, so a copy is made that forces this throwaway database instead (it can never fall back to the shop database).
  TESTXML=".phpunit.mysql-$$.xml"
  sed -e "s#name=\"DB_CONNECTION\" value=\"sqlite\"#name=\"DB_CONNECTION\" value=\"mysql\"#" -e "s#name=\"DB_DATABASE\" value=\":memory:\"#name=\"DB_DATABASE\" value=\"$DB\"#" phpunit.xml >"$TESTXML"
  grep -q "value=\"$DB\"" "$TESTXML" && ! grep -q ':memory:' "$TESTXML" || fail "could not point the test configuration at the throwaway database"
  "$PHP" vendor/bin/phpunit --configuration "$TESTXML" >"$WORK/test.log" 2>&1 || { grep -E '^[0-9]+\) |Tests: |FAILURES|ERRORS' "$WORK/test.log" | tail -40; fail "tests"; }
  grep -E '^OK|Tests: ' "$WORK/test.log" | tail -1
  "$PHP" artisan migrate:fresh --force --no-ansi >/dev/null 2>&1
fi

echo "== backup with mysqldump, then restore it (backup:verify)"
"$PHP" artisan db:seed --force --no-ansi >"$WORK/seed.log" 2>&1 || { tail -20 "$WORK/seed.log"; fail "seeding"; }
export BACKUP_PATH="$WORK/backups" BACKUP_MYSQLDUMP="$MYSQLDUMP_BIN" BACKUP_MYSQL="$MYSQL_BIN"
"$PHP" artisan backup:run --no-files --no-ansi || fail "backup:run"
"$PHP" artisan backup:verify --no-ansi || fail "backup:verify (the account also needs CREATE and DROP on pharmaflow_verify_%)"

echo "PASS: the checks passed on $version"
