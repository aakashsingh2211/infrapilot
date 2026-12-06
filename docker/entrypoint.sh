#!/bin/sh
# Generates a persistent APP_KEY on first start (stored in the storage volume)
# so Docker users need no manual secret handling.
set -e
cd /var/www/infrapilot
mkdir -p storage/logs storage/backups
if [ -z "${APP_KEY:-}" ]; then
  if [ ! -s storage/.app_key ]; then
    php -r 'echo bin2hex(random_bytes(32));' > storage/.app_key
    chmod 600 storage/.app_key
  fi
  APP_KEY="$(cat storage/.app_key)"
  export APP_KEY
fi
chown -R www-data:www-data storage
# Optional unattended install (set INFRAPILOT_ADMIN_EMAIL + INFRAPILOT_ADMIN_PASSWORD)
if [ "${1:-}" = "apache2-foreground" ] && [ -n "${INFRAPILOT_ADMIN_EMAIL:-}" ] && [ -n "${INFRAPILOT_ADMIN_PASSWORD:-}" ] && [ ! -f storage/installed.lock ]; then
  for i in $(seq 1 30); do
    if su -s /bin/sh www-data -c "APP_KEY=$APP_KEY php bin/install.php --admin-email=\"$INFRAPILOT_ADMIN_EMAIL\" --admin-name=\"${INFRAPILOT_ADMIN_NAME:-Administrator}\" --org=\"${INFRAPILOT_ORG:-My Organisation}\" --timezone=\"${INFRAPILOT_TIMEZONE:-UTC}\"" ; then break; fi
    echo "Waiting for database ($i/30)..."; sleep 2
  done
fi
if [ "${1:-}" = "apache2-foreground" ]; then
  exec "$@"
fi
# Any other command (e.g. the scheduler) runs as www-data
exec su -s /bin/sh www-data -c "APP_KEY=$APP_KEY $*"
