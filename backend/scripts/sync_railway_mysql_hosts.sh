#!/bin/sh
# Linux helper: map MySQL cert CN (DB_HOST) to the current Railway proxy IP.
# Requires write access to /etc/hosts (container root or sudo).
set -eu

PROXY_HOST="${RAILWAY_MYSQL_PROXY_HOST:-interchange.proxy.rlwy.net}"
CERT_CN="${DB_HOST:-MySQL_Server_9.7.4_Auto_Generated_Server_Certificate}"
MARKER="campusconnect-railway-tls"

IP="$(getent ahostsv4 "${PROXY_HOST}" | awk '{print $1; exit}')"
if [ -z "${IP}" ]; then
  IP="$(dig +short "${PROXY_HOST}" A | awk 'NR==1 {print; exit}')"
fi
if [ -z "${IP}" ]; then
  echo "failed to resolve ${PROXY_HOST}" >&2
  exit 1
fi

TMP="$(mktemp)"
grep -v "${MARKER}" /etc/hosts > "${TMP}" || true
printf '%s %s # %s\n' "${IP}" "${CERT_CN}" "${MARKER}" >> "${TMP}"
cat "${TMP}" > /etc/hosts
rm -f "${TMP}"
echo "synced ${CERT_CN} -> ${IP} (${PROXY_HOST})"
