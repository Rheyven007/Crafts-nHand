# Crafts N Hand — Modern monochrome edition

**Start with [UPGRADE.md](UPGRADE.md)** for installation, configuration, the new features, and testing. See [FEATURE_STATUS.md](FEATURE_STATUS.md) for implemented, partial, and remaining audit items.

The original setup reference follows; where it differs, UPGRADE.md takes precedence.

---

# Crafts N Hand

A responsive handmade-goods storefront and operations workspace built with HTML, CSS, vanilla JavaScript, plain PHP, and MySQL/MariaDB. The app supports Cash on Delivery, customer orders and returns, and role-based Admin, Staff, Express, and System Admin workspaces.

Use **[DEPLOYMENT_READINESS.md](DEPLOYMENT_READINESS.md)** for production setup and **[MANUAL_SETUP.md](MANUAL_SETUP.md)** for hosting, workers, and operational details. This project does not include a live payment gateway, courier feed, map/geocoding provider, email/SMS provider, or automated money transfer.

## Production installation

Production starts without preview users or sample catalog data. Configure a dedicated database and approved delivery settings first; checkout remains disabled until both delivery zone and fee are configured.

1. Set `CNH_ENV=production`, database connection variables, `CNH_DELIVERY_ZONE`, `CNH_DELIVERY_FEE_CENTAVOS`, and `CNH_DEMO=false` in the PHP service environment.
2. Serve **only** `public/` over HTTPS. Keep `app/`, `database/`, `scripts/`, and `storage/` outside the public web root.
3. Run `php scripts/setup.php` against a new dedicated database. Setup applies migrations and does not seed demo users or products.
4. Provision a System Admin and a CNH Admin with `scripts/create-account.php`. Add real catalog items and stock from the staff workspace.
5. Review policies, roles, delivery coverage, backups, worker scheduling, and the checklist in `DEPLOYMENT_READINESS.md` before opening the storefront.

## Private local preview

A private, loopback-only role preview is available for development—not production. Set `CNH_ENV=development`, `CNH_DEMO=true`, and local delivery values, then run `php scripts/setup.php --seed-demo`. Demo seed passwords are randomly generated unless a test-only password is explicitly supplied. On the local sign-in dialog, press **Ctrl+Alt+A** to reveal role-workspace preview buttons; no demo password is included in browser JavaScript. The server additionally checks the development flag and loopback host before allowing preview sign-in.

## Included workflows

- Responsive storefront with search, categories, product variants, stock/availability filters, cart, and structured COD checkout.
- Customer orders, cancellation requests, receipt acknowledgement, saved addresses, notifications, and item-level returns.
- CNH Admin catalog and variant maintenance, order oversight, return decisions, and COD reconciliation.
- CNH Staff inventory movements, picking/packing, warehouse handback, and return inspection.
- CNH Express confirmation, dispatch, proof of delivery, COD collection, pickups, and handover batches.
- System Admin account roles/status, operational health signals, and searchable append-only audit records.

## Local development quickstart (XAMPP / PowerShell)

Use a dedicated local database only. The following values are examples for a private developer machine; do not reuse root or empty-password access on a public server.

```powershell
$env:CNH_ENV='development'
$env:CNH_DEMO='true'
$env:CNH_DB_DSN='mysql:host=127.0.0.1;port=3306;dbname=cnh_prototype;charset=utf8mb4'
$env:CNH_DB_USER='root'
$env:CNH_DB_PASSWORD=''
$env:CNH_DELIVERY_FEE_CENTAVOS='5000'
$env:CNH_DELIVERY_ZONE='Demo Manila'
& C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS cnh_prototype CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
& C:\xampp\php\php.exe scripts/setup.php --seed-demo
& C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public
```

Open `http://127.0.0.1:8080`. Use Ctrl+Alt+A on the sign-in dialog to select a local preview role. Separate browser profiles are useful for testing simultaneous roles. `scripts/tracking.php` generates fictional locations only in explicit local demo mode; do not run it for production tracking.

## Verification

```powershell
& C:\xampp\php\php.exe tests/acceptance.php
& 'C:\Program Files\nodejs\node.exe' --check public/assets/js/app.js
# Start the configured local PHP server first:
& 'C:\Program Files\nodejs\node.exe' tests/browser-smoke.mjs
```

The API acceptance suite creates and drops its own disposable `cnh_test_*` database; never run it against production. Browser checks use the configured local app and write temporary screenshots under `.runtime/`. See [VERIFICATION.md](VERIFICATION.md) for prior recorded results and [REDESIGN_HANDOFF.md](REDESIGN_HANDOFF.md) for this UI pass's mock-driven workflow checks and limitations.

## Important limits

Product details support one image per product in the current data model. COD is the only payment method. Refund references are recorded manually; the app does not send money. Courier tracking remains disconnected in production; simulated tracking is only available in development preview mode. Select a real coverage/fee policy and configure an actual courier/map integration if live location tracking is required.
