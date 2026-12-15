#!/bin/sh
# Supervised MySQL TLS proxy loop. Restarts on exit; never blocks the HTTP server.
set -eu

LISTEN_HOST="${1:-127.0.0.1}"
LISTEN_PORT="${2:-3307}"
UPSTREAM_HOST="${3:-interchange.proxy.rlwy.net}"
UPSTREAM_PORT="${4:-22639}"
CA_FILE="${5:-/var/www/html/certs/railway-mysql-ca.pem}"
CERT_CN="${6:-MySQL_Server_9.7.4_Auto_Generated_Server_Certificate}"

if [ ! -r "${CA_FILE}" ]; then
  echo "railway-tls: proxy supervisor: CA not readable: ${CA_FILE}" >&2
  exit 1
fi

echo "railway-tls: proxy supervisor starting (verify peer_name=${CERT_CN})" >&2
while true; do
  echo "railway-tls: launching mysql_ssl_proxy.php on ${LISTEN_HOST}:${LISTEN_PORT}" >&2
  php /var/www/html/docker/mysql_ssl_proxy.php \
    "${LISTEN_HOST}" "${LISTEN_PORT}" "${UPSTREAM_HOST}" "${UPSTREAM_PORT}" "${CA_FILE}" "${CERT_CN}" \
    && rc=0 || rc=$?
  echo "railway-tls: proxy exited rc=${rc}; restarting in 2s" >&2
  sleep 2
done
