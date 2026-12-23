#!/bin/sh
set -e

cd /app

# Ensure writable dirs exist (for mounted volumes)
mkdir -p /app/app/data /app/app/logs /app/app/output/compteur /app/app/output/pointeuse

echo "[entrypoint] Starting cron..."
crond -l 2

echo "[entrypoint] Starting web server on 0.0.0.0:8080"
exec php -S 0.0.0.0:8080 index.php
