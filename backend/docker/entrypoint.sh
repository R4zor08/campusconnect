#!/bin/sh
# Start stunnel TLS client to Railway MySQL with CA + hostname verification.
# Laravel then uses 127.0.0.1 (loopback). Railway TLS verification is NOT disabled.
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-interchange.proxy.rlwy.net}"
PROXY_PORT="${RAILWAY_MYSQL_PROXY_PORT:-22639}"
CERT_CN="${RAILWAY_MYSQL_CERT_CN:-MySQL_Server_9.7.4_Auto_Generated_Server_Certificate}"
CA_FILE="${MYSQL_ATTR_SSL_CA:-/var/www/html/certs/railway-mysql-ca.pem}"
LOCAL_PORT="${RAILWAY_MYSQL_LOCAL_PORT:-3307}"

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

if [ ! -r "${CA_FILE}" ]; then
  echo "railway-tls: ERROR CA file not readable: ${CA_FILE}" >&2
  exec "$@"
fi

STUNNEL_BIN=""
if command -v stunnel >/dev/null 2>&1; then
  STUNNEL_BIN="$(command -v stunnel)"
elif command -v stunnel4 >/dev/null 2>&1; then
  STUNNEL_BIN="$(command -v stunnel4)"
fi

if [ -z "${STUNNEL_BIN}" ]; then
  echo "railway-tls: ERROR stunnel not installed" >&2
  exec "$@"
fi

CONF="/tmp/stunnel-railway-mysql.conf"
cat > "${CONF}" <<EOF
foreground = yes
pid =
debug = 4
output = /dev/stderr
syslog = no

[railway-mysql]
client = yes
accept = 127.0.0.1:${LOCAL_PORT}
connect = ${PROXY_HOST}:${PROXY_PORT}
CAfile = ${CA_FILE}
verifyChain = yes
checkHost = ${CERT_CN}
TIMEOUTconnect = 30
TIMEOUTidle = 86400
EOF

echo "railway-tls: starting stunnel ${PROXY_HOST}:${PROXY_PORT} -> 127.0.0.1:${LOCAL_PORT} (verifyChain+checkHost=${CERT_CN})"
"${STUNNEL_BIN}" "${CONF}" &
STUNNEL_PID=$!

i=0
while [ "$i" -lt 40 ]; do
  if php -r '$s=@fsockopen("127.0.0.1",(int)$argv[1],$e,$st,1); if($s){fclose($s); exit(0);} exit(1);' "${LOCAL_PORT}"; then
    echo "railway-tls: stunnel listening on 127.0.0.1:${LOCAL_PORT} (pid ${STUNNEL_PID})"
    break
  fi
  i=$((i + 1))
  sleep 0.5
done

if ! kill -0 "${STUNNEL_PID}" 2>/dev/null; then
  echo "railway-tls: ERROR stunnel exited early" >&2
else
  export DB_HOST=127.0.0.1
  export DB_PORT="${LOCAL_PORT}"
  export DB_DATABASE="${DB_DATABASE:-campusconnect_db}"
  unset MYSQL_ATTR_SSL_CA || true
  export MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=false
  echo "railway-tls: Laravel DB_HOST=127.0.0.1 DB_PORT=${LOCAL_PORT} (TLS verified by stunnel)"
fi

exec "$@"
