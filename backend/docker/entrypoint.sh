#!/bin/sh
# Start MySQL-aware TLS proxy with CA + hostname (cert CN) verification, then
# point Laravel at 127.0.0.1. Railway TLS verification is NOT disabled.
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-interchange.proxy.rlwy.net}"
PROXY_PORT="${RAILWAY_MYSQL_PROXY_PORT:-22639}"
CERT_CN="${RAILWAY_MYSQL_CERT_CN:-MySQL_Server_9.7.4_Auto_Generated_Server_Certificate}"
CA_FILE="${MYSQL_ATTR_SSL_CA:-/var/www/html/certs/railway-mysql-ca.pem}"
LOCAL_PORT="${RAILWAY_MYSQL_LOCAL_PORT:-3307}"

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

if [ ! -r "${CA_FILE}" ]; then
  echo "railway-tls: ERROR CA not readable: ${CA_FILE}" >&2
  exec "$@"
fi

echo "railway-tls: starting mysql_ssl_proxy.php (verify peer_name=${CERT_CN})"
php /var/www/html/docker/mysql_ssl_proxy.php 127.0.0.1 "${LOCAL_PORT}" "${PROXY_HOST}" "${PROXY_PORT}" "${CA_FILE}" "${CERT_CN}" &
PROXY_PID=$!

READY_FILE="/tmp/campusconnect_mysql_proxy_${LOCAL_PORT}.ready"
i=0
while [ "$i" -lt 40 ]; do
  if [ -f "${READY_FILE}" ] && kill -0 "${PROXY_PID}" 2>/dev/null; then
    echo "railway-tls: proxy listening on 127.0.0.1:${LOCAL_PORT} (pid ${PROXY_PID})"
    break
  fi
  i=$((i + 1))
  sleep 0.5
done

if ! kill -0 "${PROXY_PID}" 2>/dev/null; then
  echo "railway-tls: ERROR proxy exited early" >&2
else
  export DB_HOST=127.0.0.1
  export DB_PORT="${LOCAL_PORT}"
  export DB_DATABASE="${DB_DATABASE:-campusconnect_db}"
  unset MYSQL_ATTR_SSL_CA || true
  export MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=false
  echo "railway-tls: Laravel -> 127.0.0.1:${LOCAL_PORT}; upstream TLS verified against CA+CN"

  if [ -n "${DB_USERNAME:-}" ] && [ -n "${DB_PASSWORD:-}" ]; then
    if php -d default_socket_timeout=15 -r '$p=@new PDO("mysql:host=127.0.0.1;port=".(getenv("DB_PORT")?:3307).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT=>15, PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); $p->query("select 1"); echo "ok";' \
      >/dev/null 2>/tmp/campusconnect_proxy_smoke.err; then
      echo "railway-tls: smoke PDO via proxy OK"
    else
      echo "railway-tls: ERROR smoke PDO via proxy failed" >&2
      sed -e 's/password=[^ ;]*/password=***/gi' /tmp/campusconnect_proxy_smoke.err >&2 || true
    fi
  else
    echo "railway-tls: WARN DB_USERNAME/DB_PASSWORD missing; skip smoke" >&2
  fi
fi

exec "$@"
