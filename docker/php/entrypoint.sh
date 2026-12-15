#!/bin/sh
set -e

# PHP-FPM workers and queue/scheduler containers run as www-data, while root
# CLI sessions (docker compose exec php, release scripts) can leave root-owned
# files under storage or bootstrap/cache. Repair ownership on container start
# so normal `docker compose up` heals the bind mount before FPM serves requests.
if [ "$(id -u)" = "0" ]; then
  mkdir -p /var/www/storage /var/www/bootstrap/cache
  chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache
fi

exec docker-php-entrypoint "$@"
