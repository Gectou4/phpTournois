#!/bin/sh
set -e
php /var/www/html/docker/setup.php
exec docker-php-entrypoint "$@"
