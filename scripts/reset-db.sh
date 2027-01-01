#!/usr/bin/env bash
# Rebuild a local database from the committed schema, test accounts and fixtures.
#
# Usage: scripts/reset-db.sh [database]
#   Defaults to `xem`, the database the app uses unless DB_NAME says otherwise.
#   Refuses `xem_prod`; reload that one with scripts/import-anon-dump.sh.
set -euo pipefail

ROOT_PASSWORD=root # MARIADB_ROOT_PASSWORD in compose.yaml
DB="${1:-xem}"

cd "$(dirname "$0")/.."

case "$DB" in
	xem_prod)
		echo "Refusing to reset xem_prod; reload it with scripts/import-anon-dump.sh" >&2
		exit 1
		;;
	'' | *[!A-Za-z0-9_]*)
		echo "Invalid database name: '$DB'" >&2
		exit 1
		;;
esac

db_root() {
	docker compose exec -T -e MYSQL_PWD="$ROOT_PASSWORD" db mariadb -uroot "$@"
}

if ! db_root -e 'SELECT 1' >/dev/null 2>&1; then
	echo "Database container is not running. Start it with: docker compose up -d db" >&2
	exit 1
fi

echo "Recreating database \`$DB\`..."
db_root -e "DROP DATABASE IF EXISTS \`$DB\`;
	CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
	GRANT ALL PRIVILEGES ON \`$DB\`.* TO 'xem'@'%';"

for file in project_meta_data/xem.sql docker/db/init/02-test-users.sql docker/db/init/03-fixtures.sql docker/db/init/04-large-show.sql; do
	echo "Loading $file"
	db_root "$DB" < "$file"
done

# CodeIgniter's page cache is keyed by URL only and would keep serving pages from the old data.
if docker compose exec -T app true >/dev/null 2>&1; then
	docker compose exec -T app find /var/www/html/application/cache -mindepth 1 -delete
fi

db_root -N "$DB" -e "SELECT CONCAT(
	(SELECT COUNT(*) FROM elements WHERE parent = 0), ' shows, ',
	(SELECT COUNT(*) FROM elements WHERE parent > 0), ' drafts, ',
	(SELECT COUNT(*) FROM users), ' users')"
echo "Done."
