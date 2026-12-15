#!/bin/sh
# Boot order (Render health requires /up quickly):
# 1) Prepare storage
# 2) Start MySQL TLS proxy supervisor in background (non-blocking)
# 3) Point Laravel at loopback for DB (upstream TLS still verified in proxy)
# 4) Optional fast config caches
# 5) exec HTTP server as main process on 0.0.0.0:${PORT:-10000}
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-interchange.proxy.rlwy.net}"
PROXY_PORT="${RAILWAY_MYSQL_PROXY_PORT:-22639}"
CERT_CN="${RAILWAY_MYSQL_CERT_CN:-MySQL_Server_9.7.4_Auto_Generated_Server_Certificate}"
CA_FILE="${MYSQL_ATTR_SSL_CA:-/var/www/html/certs/railway-mysql-ca.pem}"
LOCAL_PORT="${RAILWAY_MYSQL_LOCAL_PORT:-3307}"
PORT="${PORT:-10000}"
export PORT
# Keep /up responsive even if a DB/request worker blocks (single-thread serve deadlock).
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

READY_FILE="/tmp/campusconnect_mysql_proxy_${LOCAL_PORT}.ready"
rm -f "${READY_FILE}" 2>/dev/null || true

if [ -r "${CA_FILE}" ]; then
  # Detach supervisor so exec'd HTTP server does not SIGHUP it.
  nohup sh /var/www/html/docker/run_proxy.sh \
    127.0.0.1 "${LOCAL_PORT}" "${PROXY_HOST}" "${PROXY_PORT}" "${CA_FILE}" "${CERT_CN}" \
    >/tmp/campusconnect_mysql_proxy.log 2>&1 &
  echo $! >/tmp/campusconnect_mysql_proxy_supervisor.pid
  echo "railway-tls: proxy supervisor pid $(cat /tmp/campusconnect_mysql_proxy_supervisor.pid)"

  # Bounded readiness wait (max ~2s). Never block boot on DB/proxy handshake.
  i=0
  while [ "$i" -lt 4 ]; do
    if [ -f "${READY_FILE}" ]; then
      echo "railway-tls: proxy ready on 127.0.0.1:${LOCAL_PORT}"
      break
    fi
    i=$((i + 1))
    sleep 0.5
  done
  if [ ! -f "${READY_FILE}" ]; then
    echo "railway-tls: WARN proxy not ready within 2s; continuing HTTP boot" >&2
  fi

  export DB_HOST=127.0.0.1
  export DB_PORT="${LOCAL_PORT}"
  export DB_DATABASE="${DB_DATABASE:-campusconnect_db}"
  # Local hop is cleartext loopback; Railway TLS is verified inside the proxy.
  # Export empty CA (do not unset) so Laravel Dotenv cannot re-inject Render's CA
  # and force PDO TLS against the cleartext local proxy.
  export MYSQL_ATTR_SSL_CA=
  export MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=false
  echo "railway-tls: Laravel DB_HOST=127.0.0.1 DB_PORT=${LOCAL_PORT} (upstream TLS verify ON)"
else
  echo "railway-tls: ERROR CA not readable (${CA_FILE}); starting without proxy" >&2
fi

# Warm caches in background — never delay HTTP listen / Render /up.
(
  php artisan config:cache >/tmp/artisan_config_cache.log 2>&1 || true
  php artisan route:cache >/tmp/artisan_route_cache.log 2>&1 || true
  php artisan view:cache >/tmp/artisan_view_cache.log 2>&1 || true
) >/tmp/artisan_cache_bg.log 2>&1 &

echo "railway-tls: starting HTTP on 0.0.0.0:${PORT}"
if [ "$#" -gt 0 ]; then
  exec "$@"
fi
exec php artisan serve --host=0.0.0.0 --port="${PORT}" --no-reload
