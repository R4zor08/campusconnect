#!/bin/sh
# Map MySQL cert CN (DB_HOST) to the live Railway TCP proxy IP so PDO can verify
# certificate hostname without a fixed IP and without disabling TLS verification.
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-}"
CERT_CN="${DB_HOST:-}"
MARKER="campusconnect-railway-tls"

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

if [ -n "${PROXY_HOST}" ] && [ -n "${CERT_CN}" ] && [ "${PROXY_HOST}" != "${CERT_CN}" ]; then
  IP="$(resolve_proxy_ip "${PROXY_HOST}")"
  if [ -n "${IP}" ] && [ -w /etc/hosts ]; then
    TMP="$(mktemp)"
    grep -v "${MARKER}" /etc/hosts > "${TMP}" || true
    printf '%s %s # %s\n' "${IP}" "${CERT_CN}" "${MARKER}" >> "${TMP}"
    cat "${TMP}" > /etc/hosts
    rm -f "${TMP}"
    RESOLVED="$(getent hosts "${CERT_CN}" 2>/dev/null | awk '{print $1; exit}' || true)"
    if [ "${RESOLVED}" = "${IP}" ]; then
      echo "railway-tls-hosts: OK ${CERT_CN} -> ${IP} (from ${PROXY_HOST})"
    else
      echo "railway-tls-hosts: WARN wrote mapping but resolve check got '${RESOLVED}'" >&2
    fi
  else
    echo "railway-tls-hosts: ERROR cannot map ${CERT_CN} (ip='${IP}', hosts_writable=$([ -w /etc/hosts ] && echo yes || echo no))" >&2
  fi
elif [ -n "${PROXY_HOST}" ] && [ "${PROXY_HOST}" = "${CERT_CN}" ]; then
  echo "railway-tls-hosts: ERROR DB_HOST must be the MySQL certificate CN, not ${PROXY_HOST}" >&2
fi

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

exec "$@"
