#!/bin/sh
# Map MySQL cert CN -> live Railway proxy IP, then use PDO MYSQL_ATTR_SSL_* with verify.
# (MySQL speaks cleartext then SSLRequest; generic TLS wrappers like stunnel cannot be used.)
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-interchange.proxy.rlwy.net}"
CERT_CN="${RAILWAY_MYSQL_CERT_CN:-MySQL_Server_9.7.4_Auto_Generated_Server_Certificate}"
MARKER="campusconnect-railway-tls"

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# Remap proxy hostname DB_HOST to cert CN before config:cache
case "${DB_HOST:-}" in
  *.rlwy.net|*.railway.app|*.proxy.rlwy.net|"")
    export DB_HOST="${CERT_CN}"
    echo "railway-tls: DB_HOST set to cert CN (${CERT_CN})"
    ;;
esac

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
if [ -n "${IP}" ] && [ -n "${DB_HOST}" ] && [ -w /etc/hosts ]; then
  TMP="$(mktemp)"
  grep -v "${MARKER}" /etc/hosts > "${TMP}" || true
  printf '%s %s # %s\n' "${IP}" "${DB_HOST}" "${MARKER}" >> "${TMP}"
  cat "${TMP}" > /etc/hosts
  rm -f "${TMP}"
  RESOLVED="$(getent hosts "${DB_HOST}" 2>/dev/null | awk '{print $1; exit}' || true)"
  echo "railway-tls: hosts map ${DB_HOST} -> ${IP} (resolve=${RESOLVED:-none})"
else
  echo "railway-tls: ERROR cannot write hosts mapping (ip=${IP:-none} writable=$([ -w /etc/hosts ] && echo yes || echo no))" >&2
fi

export MYSQL_ATTR_SSL_CA="${MYSQL_ATTR_SSL_CA:-/var/www/html/certs/railway-mysql-ca.pem}"
export MYSQL_ATTR_SSL_VERIFY_SERVER_CERT="${MYSQL_ATTR_SSL_VERIFY_SERVER_CERT:-true}"
export DB_DATABASE="${DB_DATABASE:-campusconnect_db}"
export DB_PORT="${DB_PORT:-22639}"

exec "$@"
