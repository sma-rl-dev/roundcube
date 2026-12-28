#!/usr/bin/env bash
set -euo pipefail

mkdir -p /var/lib/roundcube /var/www/html/logs /var/www/html/temp
chown -R www-data:www-data /var/lib/roundcube /var/www/html/logs /var/www/html/temp
chmod 775 /var/lib/roundcube /var/www/html/logs /var/www/html/temp

exec "$@"
