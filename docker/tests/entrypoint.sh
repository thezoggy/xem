#!/bin/sh
set -e

# vendor/ is a named volume, so this is a no-op after the first run unless composer.lock changed.
composer install --no-interaction --no-progress --quiet

exec vendor/bin/phpunit "$@"
