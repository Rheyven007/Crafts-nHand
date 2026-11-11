# Deployment readiness checklist

This is an application handoff checklist, not a claim that external business services or hosting have been provisioned. The production-safe defaults disable demo shortcuts, demo seeding, and simulated tracking. Orders are rejected until a real delivery zone and fee are configured.

## 1. Prepare the service

- Deploy on a supported PHP 8.2+ host with PDO MySQL, mbstring, fileinfo, JSON and sessions; use MySQL 8+ or MariaDB 10.4+ with InnoDB.
- Use a dedicated, empty application database. Back it up before every migration.
- Use a migration account with schema privileges for setup, then use a least-privilege runtime database account.
- Set PHP's document root to `public/` only. Never expose `app/`, `database/`, `scripts/`, `storage/`, `.runtime/`, or `app/config.local.php` as public files.
- Enable HTTPS and verify secure, HttpOnly, SameSite session cookies through the actual proxy/web server.
- Give the PHP service account only the required write access to `storage/` and the session directory. Configure backups and test a restore.

## 2. Required environment configuration

Set these values in the PHP service environment or in a private local configuration file outside `public/`:

```text
CNH_ENV=production
CNH_DEMO=false
CNH_DB_DSN=mysql:host=DB_HOST;port=3306;dbname=APP_DATABASE;charset=utf8mb4
CNH_DB_USER=APP_RUNTIME_USER
CNH_DB_PASSWORD=LONG_RANDOM_SECRET
CNH_DELIVERY_ZONE=APPROVED_SERVICE_AREA
CNH_DELIVERY_FEE_CENTAVOS=APPROVED_FEE_IN_CENTAVOS
```

Do not use a database root account or a blank database password for a shared deployment. Checkout stays unavailable until both delivery settings are provided. Verify the address/zone behavior and fee with the business owner before accepting orders.

## 3. Fresh production database and staff access

1. Back up and verify the target is a new, dedicated database.
2. Run `php scripts/setup.php` with production database variables set. The default setup applies migrations **without** demo users or products.
3. Provision one System Admin and one CNH Admin from a protected CLI with `CNH_ACCOUNT_NAME`, `CNH_ACCOUNT_EMAIL`, `CNH_ACCOUNT_PASSWORD` (12+ characters), and `CNH_ACCOUNT_ROLE` (`system` or `admin`) set. Run `php scripts/create-account.php`; clear the password variable immediately afterward.
4. Sign in as System Admin and assign staff roles only to named, authorized accounts. Public signup is limited to customer accounts.
5. Create actual product records, variants, prices, SKU values, imagery, and opening stock. Verify published catalog visibility and sold-out behavior.
6. Check that checkout shows the configured address zone and exact COD due; place a controlled test order only in a staging database.

Example protected CLI provisioning (PowerShell):

```powershell
$env:CNH_ACCOUNT_NAME='Initial System Administrator'
$env:CNH_ACCOUNT_EMAIL='admin@example.com'
$env:CNH_ACCOUNT_ROLE='system'
$env:CNH_ACCOUNT_PASSWORD=Read-Host 'Temporary strong password'
& C:\xampp\php\php.exe scripts/create-account.php
Remove-Item Env:CNH_ACCOUNT_PASSWORD
```

Repeat for the CNH Admin with role `admin`. Do not commit credentials or paste them into customer-facing pages.

## 4. Upgrading a database that already contains preview records

Setup does not delete or rewrite existing business data. When production mode is active, sign-in for the reserved `@cnh.demo` accounts and the local preview endpoint are blocked. Before launch, review existing users, orders, and published products in a backup or staging copy. Disable or remove preview accounts and archive fictional products through an authorized Admin after confirming they are not real business records. Do not run broad deletion SQL against an existing database.

## 5. Private local previews only

To create fictional preview data on a developer workstation, explicitly set `CNH_ENV=development`, `CNH_DEMO=true`, local-only DB credentials, and local delivery settings, then run:

```text
php scripts/setup.php --seed-demo
```

This option refuses to run unless the development demo flag is enabled. Seed accounts receive a random password by default. The login dialog's Ctrl+Alt+A reveals workspace preview buttons, which call a loopback-only server endpoint; it does not reveal passwords and is unavailable in production. Never expose the development server or demo database to the public Internet.

## 6. Business and integration decisions still required

- Confirm delivery area coverage, flat/variable delivery fee, COD collection handling, phone validation, and delivery promise.
- Approve cancellation and return windows, inspection criteria, refund ownership, evidence retention, and customer-facing legal/privacy terms.
- Provision an approved COD remittance and refund process. The app records a refund outcome/reference only; it does not issue money.
- Decide whether to connect a courier's live location feed and a mapping/geocoding provider. Production tracking is currently disconnected; the SVG route simulation is local-preview only.
- Email/SMS delivery is not connected. Customers currently see in-app status/notifications only. Choose notification channels, consent wording, and a delivery policy if required.
- Online payment is not connected; Cash on Delivery is the only checkout method.
- Configure monitoring, log access/retention, scheduled expiry worker, alert ownership, incident response, backups, restore checks, and a rollback procedure.

## 7. Verification required on the target host

- Run `php tests/acceptance.php` only against a safe development database; the suite creates/drops a disposable test database and requires database creation privileges.
- Run `node tests/browser-smoke.mjs` against the target staging site with Chrome installed.
- Test signup, password mismatch, login throttling, logout/session rotation, CSRF, roles, customer data boundaries, inventory reservations, COD reconciliation, and returns against the target PHP/MySQL stack.
- Review desktop/mobile journeys and keyboard navigation; perform a separate accessibility/security review before a public launch.
- Confirm worker scheduling: `scripts/expire.php` is applicable; `scripts/tracking.php` is explicitly blocked unless running local development preview mode.

The editing environment used for this handoff did not include PHP or MySQL/MariaDB, so live database acceptance tests have not been rerun here.
