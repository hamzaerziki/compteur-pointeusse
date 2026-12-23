FROM node:20-alpine AS frontend-build
WORKDIR /build
COPY frontend/package*.json ./
RUN npm install --no-audit --no-fund
COPY frontend/ ./
RUN npm run build

FROM php:8.2-cli-alpine
WORKDIR /app

RUN apk add --no-cache tzdata busybox-suid sqlite-dev \
    && docker-php-ext-install pdo_sqlite \
    && printf 'session.gc_maxlifetime=604800\nsession.cookie_lifetime=604800\nsession.cache_expire=10080\n' > /usr/local/etc/php/conf.d/session.ini \
&& cp /usr/share/zoneinfo/UTC /etc/localtime \
&& echo "UTC" > /etc/timezone

COPY . /app
COPY --from=frontend-build /build/dist /app/frontend/dist

RUN mkdir -p /app/app/data /app/app/logs /app/app/output/compteur /app/app/output/pointeuse \
    && sed -i '1s/^\xEF\xBB\xBF//' /app/docker/entrypoint.sh /app/docker/cron_run.sh \
    && sed -i 's/\r$//' /app/docker/entrypoint.sh /app/docker/cron_run.sh \
    && chmod +x /app/docker/entrypoint.sh /app/docker/cron_run.sh

# Check every minute; wrapper executes only at 21:00 in configured timezone.
RUN echo "* * * * * cd /app && /bin/sh /app/docker/cron_run.sh >> /app/app/logs/cron.log 2>&1" > /etc/crontabs/root

EXPOSE 8080

HEALTHCHECK --interval=60s --timeout=5s --start-period=15s --retries=3 \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/api.php?action=auth_status") === false ? 1 : 0);'

ENTRYPOINT ["sh", "/app/docker/entrypoint.sh"]
