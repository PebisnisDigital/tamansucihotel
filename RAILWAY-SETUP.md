# Railway staging — Taman Suci V4.1

Development only; do not enter real guest data or receive actual payments. This is a new database initialization package, not an upgrade procedure for a populated DB.

1. Create a private GitHub repository `taman-suci-hotel`, initialize with README. Upload extracted contents (including hidden files), commit to main. Do not commit real credentials. If using GitHub web upload, check that .gitignore and .dockerignore are included; preferably use GitHub Desktop.
2. Connect repo to the existing TAMAN-SUCI-HOTEL Railway project, staging environment; leave the existing MySQL service unchanged. Dockerfile installs PHP 8.3 + PDO MySQL and serves only public/ on port 8080.
3. Set these variables on the PHP website service (literal Railway references, not actual passwords):

```
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_NAME=${{MySQL.MYSQLDATABASE}}
DB_USER=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}
```

Set PREVIEW_USER (e.g. hotel-preview), PREVIEW_PASSWORD, BOOTSTRAP_ADMIN_EMAIL and BOOTSTRAP_ADMIN_PASSWORD in Railway Variables; use separate random passwords, 16+ characters. Do NOT send passwords in chat, commit to GitHub or store in this ZIP. Bootstrap only creates an owner if no admin exists. Preview is protected with HTTP Basic authentication and admin has its own login. Keep HTTPS and do not expose MySQL publicly. For staging only the initial MySQL template root credentials are referenced; use an application-specific DB user for production.

4. Deploy. On startup the script initializes schema and seeds catalog, with a schema version marker; it does not recreate owner or overwrite existing rates on restart. Health endpoint /healthz.php reports readiness only. Generate a service domain on port 8080 once healthy. Sign in to preview and open /#admin for the second login. No public access until preview authorization is explicitly removed in a later revision.
5. Test rates, room count 45 + Standard 0, booking, admin, expiry, and concurrent bookings; payment is manual only. Back up SQL before trial expiry.

Local Hostinger compatibility: existing app/config.example.php and public/ layout preserved; Dockerfile, deploy/ and Railway config are staging-only. A final Hostinger installer and security testing are not included yet. Remove staging banner and health endpoint or adapt them during production release.
