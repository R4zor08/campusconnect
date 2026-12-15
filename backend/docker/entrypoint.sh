#!/bin/sh
# Ensure PDO uses the MySQL certificate CN as DB_HOST (for TLS hostname verify)
# while mapping that CN to the live Railway TCP proxy IP (no fixed IP).
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-interchange.proxy.rlwy.net}"
CERT_CN="${RAILWAY_MYSQL_CERT_CN:-MySQL_Server_9.7.4_Auto_Generated_Server_Certificate}"
MARKER="campusconnect-railway-tls"

# If the platform set DB_HOST to the public proxy hostname, remap to cert CN
# before Laravel config:cache so certificate hostname verification can succeed.
case "${DB_HOST:-}" in
  *.rlwy.net|*.railway.app|*.proxy.rlwy.net)
    echo "railway-tls-hosts: remapping DB_HOST proxy hostname -> cert CN"
    export DB_HOST="${CERT_CN}"
    ;;
  "")
    export DB_HOST="${CERT_CN}"
    echo "railway-tls-hosts: DB_HOST empty; defaulting to cert CN"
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
  if [ "${RESOLVED}" = "${IP}" ]; then
    echo "railway-tls-hosts: OK ${DB_HOST} -> ${IP} (from ${PROXY_HOST})"
  else
    echo "railway-tls-hosts: WARN wrote mapping but resolve check got '${RESOLVED}'" >&2
  fi
else
  echo "railway-tls-hosts: ERROR cannot map DB_HOST='${DB_HOST}' via ${PROXY_HOST} (ip='${IP}', hosts_writable=$([ -w /etc/hosts ] && echo yes || echo no))" >&2
fi

# Ensure SSL defaults for Railway when unset (still verified)
export MYSQL_ATTR_SSL_CA="${MYSQL_ATTR_SSL_CA:-/var/www/html/certs/railway-mysql-ca.pem}"
export MYSQL_ATTR_SSL_VERIFY_SERVER_CERT="${MYSQL_ATTR_SSL_VERIFY_SERVER_CERT:-true}"
export DB_DATABASE="${DB_DATABASE:-campusconnect_db}"

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

exec "$@"
