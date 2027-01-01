#!/usr/bin/env bash
# Load an anonymized prod dump into the local `xem_prod` database (replacing it).
#
# Usage: scripts/import-anon-dump.sh [path/to/xem-anon-YYYYMMDD.sql.gz]
#   Defaults to the newest ~/xem-data/xem-anon-*.sql.gz.
#   Point the app at it with DB_NAME=xem_prod in .env, then `docker compose up -d`.
#
# Only accepts dumps containing the `_anonymized` marker table created by the scrub step.
set -euo pipefail

TARGET_DB=xem_prod
ROOT_PASSWORD=root # MARIADB_ROOT_PASSWORD in compose.yaml

cd "$(dirname "$0")/.."

dump="${1:-}"
if [ -z "$dump" ]; then
	dump=$(ls -1t "$HOME"/xem-data/xem-anon-*.sql.gz 2>/dev/null | head -n 1 || true)
fi
if [ -z "$dump" ] || [ ! -f "$dump" ]; then
	echo "No dump found. Pass a path or put one at ~/xem-data/xem-anon-YYYYMMDD.sql.gz" >&2
	exit 1
fi

read_dump() {
	case "$dump" in
		*.gz) gunzip -c "$dump" ;;
		*) cat "$dump" ;;
	esac
}

db_root() {
	docker compose exec -T -e MYSQL_PWD="$ROOT_PASSWORD" db mariadb -uroot "$@"
}

echo "Checking $dump for the _anonymized marker..."
# grep -c reads the whole stream; grep -q would exit early and trip pipefail via SIGPIPE.
markers=$(read_dump | grep -c 'CREATE TABLE `_anonymized`' || true)
if [ "$markers" -lt 1 ]; then
	echo "Refusing to import: no \`_anonymized\` table in $dump (not a scrubbed dump?)" >&2
	exit 1
fi
# The scrub step keeps the original emails and nicks in _pii_terms for its leftover check and must
# drop it before exporting.
pii=$(read_dump | grep -c '`_pii_terms`' || true)
if [ "$pii" -gt 0 ]; then
	echo "Refusing to import: $dump still contains the \`_pii_terms\` table (original emails and" >&2
	echo "nicknames). Delete this dump and export again after: DROP TABLE _pii_terms;" >&2
	exit 1
fi

if ! db_root -e 'SELECT 1' >/dev/null 2>&1; then
	echo "Database container is not running. Start it with: docker compose up -d db" >&2
	exit 1
fi

echo "Recreating database \`$TARGET_DB\`..."
db_root -e "DROP DATABASE IF EXISTS \`$TARGET_DB\`;
	CREATE DATABASE \`$TARGET_DB\` CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci;
	GRANT ALL PRIVILEGES ON \`$TARGET_DB\`.* TO 'xem'@'%';"

echo "Importing (this can take a minute)..."
read_dump | db_root "$TARGET_DB"

db_root "$TARGET_DB" -e "
	SELECT created_at AS anonymized_at, note FROM _anonymized;
	SELECT table_name, table_collation FROM information_schema.tables
	 WHERE table_schema = DATABASE() ORDER BY table_name;
	SELECT 'elements' AS tbl, COUNT(*) AS \`rows\` FROM elements
	UNION ALL SELECT 'names', COUNT(*) FROM names
	UNION ALL SELECT 'seasons', COUNT(*) FROM seasons
	UNION ALL SELECT 'directrules', COUNT(*) FROM directrules
	UNION ALL SELECT 'passthrus', COUNT(*) FROM passthrus
	UNION ALL SELECT 'history', COUNT(*) FROM history
	UNION ALL SELECT 'users', COUNT(*) FROM users;"

echo "Done. Set DB_NAME=$TARGET_DB in .env and run: docker compose up -d app"
