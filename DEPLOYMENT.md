# Production deployment

## Develop locally

Development Compose binds HTTP and MariaDB to loopback. Set `DEV_APP_PORT` and `DEV_DB_PORT` to change the local ports. When working without Cloudflare keys, set `TURNSTILE_REQUIRED=false` explicitly in the development environment.

## Prepare the merchant

Choose a distinct Compose project name, loopback app port, HTTPS `BASE_URL`, database name, runtime database account, and root password for each merchant. Set a random, merchant-specific `ANALYTICS_KEY` with at least 32 bytes of entropy. Keep it stable across web replicas. Rotating it starts new analytics identifiers and leaves old identifiers to expire.

```sh
cp .env.example .env.client1
chmod 600 .env.client1
${EDITOR:-vi} .env.client1
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml up -d db
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml exec db mariadb --user=root -p
```

Create separate database users from the administrative MariaDB session. Substitute the merchant's configured database name, usernames, and unique generated passwords. Match the runtime credentials to `DB_RUNTIME_USER` and `DB_RUNTIME_PASS`. Restrict account hosts where the deployment network permits it. The Compose database network is internal.

```sql
CREATE USER 'merchant_runtime'@'%' IDENTIFIED BY '<runtime-password>';
GRANT SELECT, INSERT, UPDATE, DELETE ON `merchant_db`.* TO 'merchant_runtime'@'%';
CREATE USER 'merchant_migration'@'%' IDENTIFIED BY '<migration-password>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX ON `merchant_db`.* TO 'merchant_migration'@'%';
CREATE USER 'merchant_backup'@'%' IDENTIFIED BY '<backup-password>';
GRANT SELECT ON `merchant_db`.* TO 'merchant_backup'@'%';
```

Production sets `DB_RUNTIME_DDL=false` for web requests. Keep the migration and backup credentials in operator-managed secrets. The development Compose profile can apply compatibility DDL by default. Set `DB_RUNTIME_DDL=false` in development to exercise migration-only operation. Production enforces that setting directly.

Terminate TLS at a reverse proxy and keep `APP_BIND_HOST=127.0.0.1` with a host-local proxy. Set `TRUSTED_PROXY_IPS` to the comma-separated exact addresses Apache sees for trusted ingress hops. Have the public ingress replace client-supplied forwarding headers with its own values. Forward the public host and `X-Forwarded-Proto: https`. Production forces `SESSION_COOKIE_SECURE=true`. Set `BASE_URL` to the merchant's public HTTPS URL. The checkout obtains EGP settlement for Paymob and uses the merchant display currency for cash on delivery.

## Provision the schema and first admin

Build the intended image first. Run the provisioning command with the migration credentials supplied to the one-off CLI container. Use Bash for the prompts. Enter the migration username as `DB_USER`.

```bash
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml build web
read -rp 'Migration database username: ' DB_USER
read -rsp 'Migration database password: ' DB_PASS
printf '\n'
read -rsp 'Initial admin password: ' PROVISION_ADMIN_PASSWORD
printf '\n'
export DB_USER DB_PASS PROVISION_ADMIN_PASSWORD
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml run --rm --no-deps \
  -e DB_USER -e DB_PASS -e PROVISION_ADMIN_PASSWORD web php /var/www/html/scripts/provision_store.php \
  --store-name-en='Client 1' --admin-name='Store Admin' --admin-email=admin@example.com
unset DB_USER DB_PASS PROVISION_ADMIN_PASSWORD
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml up -d --no-build web recovery
```

Use `PROVISION_ADMIN_PASSWORD` as shown above or pipe an operator-managed secret to `--admin-password-stdin`. When piping into Compose, add `-T` to the run command. The provisioner rejects a password passed as a command-line value.

The standard production deployment initializes a new database from `e-website.sql` alone. It creates the settings row and main branch with an empty catalog. The schema step is repeatable and the admin provisioner updates the account matched by email. Compose starts the web service after MariaDB can read the singleton settings row. Each project has separate database, upload, and backup volumes.

To load the sample electronics catalog, first initialize a separate sandbox project from `e-website.sql` and configure `.env.demo` for that project's database. From the repository root, import the optional seed with:

```bash
docker compose -p demo --env-file .env.demo -f docker-compose.prod.yml exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mariadb --default-character-set=utf8mb4 --user=root "$MYSQL_DATABASE"' < scripts/seed_demo_catalog.sql
```

The seed adds sample categories, products, and main-branch stock. Re-running the import preserves existing sample rows and stock counts.

## Upgrade an existing merchant

Take a database backup and retain the previous image tag. Pause checkout, reconcile open Paymob transactions and drain reservations before changing the image or payment profile. Set `APP_IMAGE` to the release tag. Create the new database roles before switching the web image. Start the database and load `DB_USER` and `DB_PASS` for the migration role into the operator's shell, then run:

```sh
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml run --rm --no-deps \
  -e DB_USER -e DB_PASS web php /var/www/html/scripts/provision_store.php --apply-schema
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml up -d \
  --no-build --no-deps --force-recreate web recovery
```

The upgrade adds the security budget and TOTP tables, coupon expiry and usage fields, and order settlement and delivery verification fields. It removes raw analytics session identifiers and adds a constraint for hashed identifiers. Legacy delivery codes without an expiration receive a 30-day window during migration. Older coupons without an expiration or maximum remain eligible under their existing rules. Coupon usage is recorded when an order or reservation commits. An eligible cancellation or expired reservation restores the recorded coupon usage once, in the same transaction as stock restoration and the order status change. The admin coupon form interprets expiration in the configured store timezone.

Set `STORE_PLAN` to `starter`, `growth`, or `pro`. The default is `pro`. Use comma-separated feature keys in `PLAN_ALLOW` and `PLAN_DENY`. A denial takes precedence over an allowance. The optional `PLAN_MAX_PRODUCTS`, `PLAN_MAX_CATEGORIES`, `PLAN_MAX_ADMINS`, and `PLAN_MAX_BRANCHES` values override tier quotas with positive integers. An empty value uses the tier quota. Use `unlimited`, `0`, or `-1` for an unlimited quota. Configure the platform display name and upgrade contacts with `PLATFORM_NAME`, `PLATFORM_UPGRADE_URL`, `PLATFORM_UPGRADE_WHATSAPP`, `PLATFORM_UPGRADE_EMAIL`, and `PLATFORM_UPGRADE_PHONE`.

Recreate the web service per merchant with the same project name to retain its volumes. Verify runtime connectivity, admin sign-in, checkout, and callback handling before reopening payment. Existing sessions may require fresh sign-in.

## Configure subscription renewals and onboarding

Set `PLAN_EXPIRES_AT` to `YYYY-MM-DD` for expiry at 23:59:59 in the configured store timezone, or to `YYYY-MM-DD HH:MM:SS` for an exact local time. An empty or invalid value leaves the subscription without an expiry. `PLAN_GRACE_DAYS` defaults to 3 and accepts integers clamped to 0–30. With `PLAN_SUSPEND_STOREFRONT=false` only the admin panel locks after grace ends. Set it to `true` to suspend the storefront as well. Set `PLAN_RENEWAL_CONTACT` to an HTTP(S) URL, WhatsApp URL, `mailto:` address, `tel:` number, or plain text.

Configure SMTP on both services. The recovery worker queues and delivers renewal emails to active full admins. Customer order and return emails use the store's public email as `Reply-To` when it is valid and differs from the SMTP sender.

With an HTTPS `BASE_URL`, add `--send-welcome --admin-lang=en` or `--send-welcome --admin-lang=ar` to the initial admin provisioning command. Omit the password input to generate an internal random password for a new admin. The worker delivers the welcome email with a one-time link that expires 24 hours after issuance. Add `--send-now` to attempt delivery during provisioning using configured SMTP.

## Configure Paymob

Set the live `PAYMOB_*` profile for production. The isolated sandbox uses `PAYMOB_TEST_MODE=true`, `PAYMOB_SANDBOX_ALLOWED=true`, and dedicated `PAYMOB_TEST_*` credentials and integration/iframe IDs. Set up the sandbox under a separate environment and database. Callback and inquiry results must match the active profile.

Configure Transaction Processed at `/api/payment-callback` and the browser return at `/payment/response`. Checkout launches through an authenticated POST. The browser return displays the server-confirmed result. Capture requires webhook verification and an authenticated Paymob transaction inquiry. The wallet destination must use a recognized Paymob HTTPS origin.

## Enable customer password recovery

Set an HTTPS `BASE_URL` and configure the existing `SMTP_*` values. Compose starts the `recovery` service from the same image as the web service, using the runtime DML credentials. The worker checks the queue every five seconds and removes expired tokens. For installations without Compose, schedule `php scripts/send_password_resets.php` under the same configuration to process a batch. If SMTP is unavailable, the store directs customers to support when the mail configuration is incomplete.

Customers with a verified Google identity are eligible. Other signed-in customers can verify their address from their profile using a code delivered to their existing email. Previously registered local accounts remain unverified until they complete this step. Customers who have already lost access can use the store support process. Self-service recovery is limited to customers. Administrators and the configured owner use the operator's account recovery process. Demo mode disables recovery.

Reset links expire after 30 minutes. The code in the link fragment stays out of HTTP request logs, and the customer can paste the fallback code if needed. Backups keep the schemas for reset tokens and pending requests and omit their rows.

## Configure database TLS

`DB_SSL_MODE=auto` requires verified TLS for database hosts other than `localhost`, `127.0.0.1`, `::1` and the Compose service `db`. Set `DB_SSL_MODE=required` to require verified TLS regardless of host. For an explicitly approved isolated connection, `DB_SSL_MODE=disabled` permits plaintext and requires an empty `DB_SSL_CA`.

Use a TCP hostname that matches the server certificate for verified TLS. On Unix, PDO uses a socket for `localhost`. Set `DB_SSL_CA` to a readable PEM CA bundle when using private or provider-specific roots. In `auto`, setting a CA explicitly requires TLS even for a local host. With no explicit path, the app looks for the OpenSSL CA bundle or the system CA file. An explicitly invalid path fails even when a system bundle is available.

For a private CA in Compose, mount the same PEM file read-only at the `DB_SSL_CA` path in both `web` and `recovery`. Define these mounts in the merchant's Compose override and pass it to normal, provisioning, and backup Compose commands. Use the provider's verified TLS requirement on the database account as well. The web process, migration CLI, recovery worker and backup CLI all validate the same connection and require a negotiated TLS cipher in verified modes.

## Configure signup and merchant media

Production defaults to `TURNSTILE_REQUIRED=true`. Provide a paired site key and secret for the public host in `BASE_URL` before enabling signup. The signup widget sends the `signup` action. The server verifies the hostname and validates the action when Siteverify returns it. Any partially configured deployment fails closed. Keep the development opt-out in its own environment file.

Images may use bundled files, managed uploads, supported raster data URLs, or HTTPS on the built-in ImgBB image host. To preserve another approved legacy HTTPS host, add its exact DNS name to the comma-separated `IMAGE_ALLOWED_HOSTS` value. Review old external HTTP URLs and migrate them to an approved HTTPS source or upload the original images. Admin icons and fonts use bundled resources.

Maintenance mode pauses customer pages and mutations, including checkout and new payment launches. The admin panel, sign-in and recovery, language switching, and Paymob callback and return routes stay available. Reconcile open payments through the existing workflow.

## Back up daily

Load the read-only backup role into `DB_USER` and `DB_PASS` from the operator's secrets and pass them to the export process.

```sh
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml exec -T \
  -u www-data -e DB_USER -e DB_PASS web php /var/www/html/scripts/backup_db.php --keep=14
```

Use the same command in a scheduled host job with access to the merchant's protected backup credentials. Backups land in `/var/backups/store` by default. A manual installation can use the Apache-denied `storage/backups` directory. Set `BACKUP_ALLOWED_ROOTS` to explicitly approved absolute paths separated by the platform path separator (`:` on Linux, `;` on Windows) before using `BACKUP_DIR` or `--output-dir` elsewhere. The destination must be within an approved root and free of filesystem links. Use a dedicated, access-restricted backup mount and encrypt off-host copies with independently managed keys before transfer. Use a retention count from 1 to 365 and periodically restore into a disposable database. Use `--gzip=false` for plain SQL. Exports include `uploaded_files` and the analytics table schema. Transient analytics rows are excluded. For external databases, configure the external `DB_*` values and make any custom CA readable inside the container. Store copies of the backups and uploads off the VPS, and schedule exports away from schema changes.

## Restore a backup

Select a backup file and import it into an empty recovery database. In Bash, enable `pipefail` so a failed read or import returns an error.

```bash
set -o pipefail
backup=/var/backups/store/store-backup-REPLACE-WITH-FILENAME.sql.gz
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml exec -T db sh -ec \
  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mariadb --user=root --execute="CREATE DATABASE restore_client1 CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"'
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml exec -T -u www-data web \
  php -r 'exit(readgzfile($argv[1]) === false ? 1 : 0);' "$backup" |
docker compose -p client1 --env-file .env.client1 -f docker-compose.prod.yml exec -T db sh -ec \
  'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mariadb --user=root --default-character-set=utf8mb4 --max-allowed-packet=64M restore_client1'
```

For plain SQL, use `readfile` in place of `readgzfile`. For large BLOBs, configure the restore server and client packet limits to accommodate the largest encoded row. Check the recovered settings, row counts, and uploads before switching a merchant to the restored database.

## Payment reconciliation and account recovery

An authenticated transaction with no local mapping, a capture received after expiry or cancellation, or an additional capture appears in the admin orders reconciliation table. Check the provider order and transaction IDs in Paymob. Handle refunds or fulfillment decisions through the operator process. The application does not recreate a released reservation or issue a refund automatically. Cancelled fulfillment for a paid order retains its payment status.

Existing password accounts can link Google from their profile by supplying the current password and selecting the verified Google account with the same email. For a legacy Google-only account, verify the customer's ownership independently before recovering access and linking. An email match alone cannot migrate an account.

The web image contains a root-owned application tree. Only uploads and the backup directory are writable within the application data mounts. The reusable Apache rules deny access to private artifacts and the audit report. Keep that report outside deployment bundles.
