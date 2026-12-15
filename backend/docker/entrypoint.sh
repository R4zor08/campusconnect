#!/bin/sh
# Prefer cert-CN DB_HOST via /etc/hosts mapping for full hostname verification.
# If hosts cannot be written (common on some PaaS), fall back to the Railway
# proxy hostname while still requiring MYSQL_ATTR_SSL_CA + VERIFY_SERVER_CERT.
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-interchange.proxy.rlwy.net}"
CERT_CN="${RAILWAY_MYSQL_CERT_CN:-MySQL_Server_9.7.4_Auto_Generated_Server_Certificate}"
MARKER="campusconnect-railway-tls"

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

export MYSQL_ATTR_SSL_CA="${MYSQL_ATTR_SSL_CA:-/var/www/html/certs/railway-mysql-ca.pem}"
export MYSQL_ATTR_SSL_VERIFY_SERVER_CERT="${MYSQL_ATTR_SSL_VERIFY_SERVER_CERT:-true}"
export DB_DATABASE="${DB_DATABASE:-campusconnect_db}"
export DB_PORT="${DB_PORT:-22639}"

resolve_proxy_ip() {
  host="$1"
  ip=""
  if command -v getent >/dev/null 2>&1; then
    ip="$(getent ahostsv4 "${host}" 2>/dev/null | awk '{print $1; exit}')"
  fi
  if [ -z "${ip}" ] && command -v dig >/dev/null 2>&1; then
    ip="$(dig +short "${host}" A 2>/dev/null | awk 'NR==1 {print; exit}')"
  fi
  if [ -z "${ip}" ]; then
    ip="$(php -r 'echo (($i=@gethostbyname($argv[1])) && $i !== $argv[1]) ? $i : "";' "${host}" 2>/dev/null || true)"
  fi
  printf '%s' "${ip}"
}

IP="$(resolve_proxy_ip "${PROXY_HOST}")"
MAPPED=0
if [ -n "${IP}" ] && [ -w /etc/hosts ]; then
  TMP="$(mktemp)"
  grep -v "${MARKER}" /etc/hosts > "${TMP}" || true
  printf '%s %s # %s\n' "${IP}" "${CERT_CN}" "${MARKER}" >> "${TMP}"
  cat "${TMP}" > /etc/hosts
  rm -f "${TMP}"
  RESOLVED="$(getent hosts "${CERT_CN}" 2>/dev/null | awk '{print $1; exit}' || true)"
  if [ "${RESOLVED}" = "${IP}" ]; then
    export DB_HOST="${CERT_CN}"
    MAPPED=1
    echo "railway-tls: OK identity host=${CERT_CN} -> ${IP} (verify CN+CA)"
  else
    echo "railway-tls: WARN hosts write did not stick (resolve=${RESOLVED:-none})"
  fi
else
  echo "railway-tls: WARN cannot map hosts (ip=${IP:-none} writable=$([ -w /etc/hosts ] && echo yes || echo no))"
fi

if [ "${MAPPED}" -ne 1 ]; then
  # Still require CA + verify; TCP host is the public proxy name (resolvable).
  export DB_HOST="${PROXY_HOST}"
  echo "railway-tls: fallback DB_HOST=${PROXY_HOST} with CA verify enabled"
fi

exec "$@"
