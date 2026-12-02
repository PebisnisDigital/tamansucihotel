#!/bin/sh
set -eu
: "${PREVIEW_USER:?Set PREVIEW_USER in Railway}"
: "${PREVIEW_PASSWORD:?Set PREVIEW_PASSWORD in Railway}"
: "${BOOTSTRAP_ADMIN_EMAIL:?Set BOOTSTRAP_ADMIN_EMAIL in Railway}"
: "${BOOTSTRAP_ADMIN_PASSWORD:?Set BOOTSTRAP_ADMIN_PASSWORD in Railway}"
if [ "${#PREVIEW_PASSWORD}" -lt 16 ] || [ "${#BOOTSTRAP_ADMIN_PASSWORD}" -lt 16 ] || [ "$PREVIEW_PASSWORD" = "$BOOTSTRAP_ADMIN_PASSWORD" ]; then
  echo 'Use distinct preview and admin passwords, each at least 16 characters.' >&2; exit 1
fi
printf '%s\n' "$PREVIEW_PASSWORD" | htpasswd -ciB /etc/apache2/hotel-preview.htpasswd "$PREVIEW_USER" >/dev/null
chown root:www-data /etc/apache2/hotel-preview.htpasswd
chmod 640 /etc/apache2/hotel-preview.htpasswd
php /var/www/hotel/deploy/bootstrap.php
php /var/www/hotel/deploy/smoke.php
exec apache2-foreground
