# Manual setup and operations

For the production gate checklist, see [DEPLOYMENT_READINESS.md](DEPLOYMENT_READINESS.md). This guide covers local XAMPP use, PHP configuration, web-root safety, and worker behavior.

## 1. Requirements

- PHP 8.2+ with PDO MySQL, mbstring, fileinfo, JSON and sessions.
- MySQL 8+ or MariaDB 10.4+ with InnoDB, JSON, foreign keys and triggers.
- A web server that serves **only** the `public/` directory; use HTTPS outside a local workstation.
- Node 22+ and Chrome only for the browser smoke tests; neither is required by the application.

## 2. Configuration

The app is production-safe by default: demo previews are disabled, sample records are not seeded, delivery settings are unset, and checkout is unavailable until configured. Prefer environment variables managed by the PHP service. `app/config.local.example.php` is a private local template; copy it to `app/config.local.php` only for local use. Never put that file inside `public/` or commit real secrets.

Set the database connection and delivery configuration before setup:

```text
CNH_ENV=production
CNH_DEMO=false
CNH_DB_DSN=mysql:host=DB_HOST;port=3306;dbname=APP_DATABASE;charset=utf8mb4
CNH_DB_USER=APP_RUNTIME_USER
CNH_DB_PASSWORD=LONG_RANDOM_SECRET
CNH_DELIVERY_ZONE=APPROVED_SERVICE_AREA
CNH_DELIVERY_FEE_CENTAVOS=APPROVED_FEE_IN_CENTAVOS
```

Use a dedicated database account. Do not use root or a blank password on a public server. Use a separate migration account if necessary, then reduce the runtime account privileges. Orders are rejected until a non-empty delivery zone and a valid fee (including zero only if explicitly approved) are configured.

## 3. Fresh install

1. Create a new, dedicated database. Back up any database before running migrations.
2. From the project root, run `php scripts/setup.php`. It applies schema migrations without demo products or users. Existing records are preserved.
3. Provision a System Admin and CNH Admin from a protected command line. Set `CNH_ACCOUNT_NAME`, `CNH_ACCOUNT_EMAIL`, `CNH_ACCOUNT_PASSWORD` (12+ characters), and `CNH_ACCOUNT_ROLE` (`system` or `admin`), then run `php scripts/create-account.php`. Clear the password environment variable afterward.
4. Sign in, create real products and variants, upload approved product images, and record opening inventory. Use System Admin to grant Staff and Express roles only to authorized accounts.
5. Follow [DEPLOYMENT_READINESS.md](DEPLOYMENT_READINESS.md) before enabling customer orders.

Public registration creates customer accounts only. It cannot grant staff/admin roles.

## 4. Private local development preview

Preview seed data and one-tap role workspaces are only for a private local development environment. They require all of:

```text
CNH_ENV=development
CNH_DEMO=true
CNH_DELIVERY_ZONE=Demo Manila
CNH_DELIVERY_FEE_CENTAVOS=5000
```

Then run `php scripts/setup.php --seed-demo` and start PHP on loopback, for example:

```powershell
& C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public
```

On the sign-in dialog, Ctrl+Alt+A reveals local workspace preview buttons. The buttons do not expose passwords; the API independently checks the development setting and loopback host. The demo seed generates random account passwords by default. Do not expose the development server, database, or preview roles to the Internet. In production, `@cnh.demo` accounts are denied by sign-in even if they remain in an older database; audit and archive old preview data before opening the store.

## 5. Web root and storage

Configure Apache/Nginx so the document root is `.../crafts_n_hand/public`, never the project root. Keep `app/`, `database/`, `scripts/`, `.runtime/`, and local config private. The app stores session files and uploads under `storage/`; grant the PHP service account only the write access it needs. Back up the database and private uploads, and apply a retention policy to return evidence and sessions.

For a local XAMPP vhost, use the public folder as `DocumentRoot`, disable directory indexes, and configure HTTPS for shared environments. Ensure a reverse proxy passes secure request information correctly so session cookies receive the `Secure` attribute.

## 6. Workers

### Order expiry

Schedule `scripts/expire.php` once per minute to release reservations for orders awaiting confirmation beyond 24 hours. Example cron:

```text
* * * * * /usr/bin/php /path/to/crafts_n_hand/scripts/expire.php
```

On Windows Task Scheduler, use `php.exe` as the program, the full script path as the argument, and the project directory as “Start in.” Monitor worker heartbeat/failure status in System Admin.

### Tracking

`scripts/tracking.php` generates fictional route positions and is explicitly blocked unless `CNH_ENV=development` and `CNH_DEMO=true`. It is a preview simulator, not a courier integration. Production live tracking is not connected; do not schedule this worker on a production service.

## 7. Current product and policy limits

- Cash on Delivery is the only checkout method; no payment provider is connected.
- The application records refund references but does not transfer money.
- The catalog has one image field per product, not a multi-photo gallery.
- Delivery coverage is a single configured zone; real address coverage/geocoding is not implemented.
- Live courier tracking, maps, email and SMS are not connected.
- Confirm the delivery fee, service area, return window, proof requirements, privacy/legal text, and support process with the business owner before launch.

See [DEPLOYMENT_READINESS.md](DEPLOYMENT_READINESS.md) for remaining integration decisions and target-host verification steps. Prior test records are in [VERIFICATION.md](VERIFICATION.md); those results are historical and are not a fresh production-host run.
