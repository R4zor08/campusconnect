#!/bin/sh
# Sync MySQL cert CN (DB_HOST) to the current Railway TCP proxy IP so PDO can
# verify hostname against the auto-generated server certificate without a fixed IP.
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-}"
CERT_CN="${DB_HOST:-}"
MARKER="campusconnect-railway-tls"

if [ -n "${PROXY_HOST}" ] && [ -n "${CERT_CN}" ] && [ "${PROXY_HOST}" != "${CERT_CN}" ]; then
  IP=""
  if command -v getent >/dev/null 2>&1; then
    IP="$(getent ahostsv4 "${PROXY_HOST}" 2>/dev/null | awk '{print $1; exit}')"
  fi
  if [ -z "${IP}" ] && command -v dig >/dev/null 2>&1; then
    IP="$(dig +short "${PROXY_HOST}" A 2>/dev/null | awk 'NR==1 {print; exit}')"
  fi
  if [ -z "${IP}" ]; then
    IP="$(php -r 'echo gethostbyname($argv[1]);' "${PROXY_HOST}" 2>/dev/null || true)"
    if [ "${IP}" = "${PROXY_HOST}" ]; then
      IP=""
    fi
  fi

  if [ -n "${IP}" ] && [ -w /etc/hosts ]; then
    TMP="$(mktemp)"
    # shellcheck disable=SC2016
    grep -v "${MARKER}" /etc/hosts > "${TMP}" || true
    printf '%s %s # %s\n' "${IP}" "${CERT_CN}" "${MARKER}" >> "${TMP}"
    cat "${TMP}" > /etc/hosts
    rm -f "${TMP}"
    echo "railway-tls-hosts: mapped ${CERT_CN} -> ${IP} (from ${PROXY_HOST})"
  else
    echo "railway-tls-hosts: WARN unable to map ${CERT_CN} (ip='${IP}')" >&2
  fi
fi

# Ensure runtime-writable Laravel paths exist
mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

exec "$@"
