#!/bin/sh
set -e

cd /app

php -r 'require "/app/app/common.php"; cron_heartbeat_write();' >> /app/app/logs/cron.log 2>&1 || true

HOUR=$(php -r '$c = require "/app/config.php"; date_default_timezone_set($c["timezone"] ?? "Africa/Casablanca"); echo date("G");')
MIN=$(php -r '$c = require "/app/config.php"; date_default_timezone_set($c["timezone"] ?? "Africa/Casablanca"); echo date("i");')

if [ "$HOUR" = "3" ] && [ "$MIN" = "05" ]; then
  php /app/app/backup.php >> /app/app/logs/cron.log 2>&1 || true
  php /app/app/backup.php --prune >> /app/app/logs/cron.log 2>&1 || true
fi

if [ "$MIN" = "00" ]; then
  php /app/run.php --compteur-health >> /app/app/logs/cron.log 2>&1
  php /app/run.php --pointeuse-health >> /app/app/logs/cron.log 2>&1

  if [ "$HOUR" = "21" ]; then
    php /app/run.php --all >> /app/app/logs/cron.log 2>&1
  fi

  php /app/run.php --network-check >> /app/app/logs/cron.log 2>&1 || true
fi
