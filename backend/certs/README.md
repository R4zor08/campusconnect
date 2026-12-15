# Railway MySQL CA (public certificate)

`railway-mysql-ca.pem` is the **public** auto-generated CA for this Railway MySQL
instance. It is used with `MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true`.

It is **not** a private key. Re-capture if Railway rotates MySQL TLS certificates:

```bash
php scripts/capture_railway_mysql_ca.php
cp storage/app/railway_tls/railway-mysql-ca.pem certs/railway-mysql-ca.pem
```

Production containers map `DB_HOST` (cert CN) to the live
`RAILWAY_MYSQL_PROXY_HOST` IP at startup via `docker/entrypoint.sh` — no fixed proxy IP.
