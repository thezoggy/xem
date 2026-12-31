#!/bin/sh
set -e

# application/cache and application/logs are named volumes (kept out of the repo checkout);
# Docker creates them root-owned, but CodeIgniter writes to them as www-data.
for dir in /var/www/html/application/cache /var/www/html/application/logs; do
	mkdir -p "$dir"
	chown www-data:www-data "$dir"
done

# CodeIgniter's page cache is keyed by URL only, so after switching DB_NAME it would keep
# serving pages built from the previous database. Start every container with an empty cache.
find /var/www/html/application/cache -mindepth 1 -delete

exec docker-php-entrypoint "$@"
