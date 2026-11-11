# Verification record

> **Historical record:** The XAMPP/PHP/MariaDB results below were recorded against an earlier revision, before the latest production-hardening changes for demo login, demo seeding, delivery configuration, and tracking simulation. They are not a verification of the current revision. The latest browser/mock checks and current backend limitations are summarized in `REDESIGN_HANDOFF.md`. Rerun the PHP acceptance suite and database-backed workflows in staging before deployment.

Verified locally on **8 November 2026** using XAMPP PHP **8.2.12**, MariaDB **10.4.32**, Node **24.19.0**, and installed Google Chrome in headless mode.

## Automated API and workflow acceptance

Command: `C:\xampp\php\php.exe tests/acceptance.php`

**Result: 50 checks passed.** Each run creates an isolated `cnh_test_*` database, runs real HTTP API requests and CLI workers, then drops that specific temporary database. The real prototype catalog and orders are not used by this suite.

| Specification scenario | Result and evidence |
|---|---|
| Purchase end to end | Pass: customer checkout → Express confirmation → Staff packing → dispatch → exact COD and proof → customer acknowledgement → cash handover → discrepancy and reconciliation |
| Last unit | Pass: two PHP processes with independent PDO connections compete simultaneously for the final unit; one order succeeds and the other returns 409 |
| Duplicate action | Pass: checkout returns the same order; repeated dispatch, delivery, acknowledgement, handover, return inspection and handback preserve one business effect |
| Cancellation and expiry | Pass: customer cancellation and the 24-hour expiry worker release reservations once; operations can approve a packed cancellation before dispatch and release stock once |
| Delivery fails | Pass: zero cash, retry, repeat failure, warehouse handback, and a mix of resalable/damaged units; only resalable inventory returns |
| Partial return | Pass: selected item quantity, balance validation, approval, a different assigned return courier, missed pickup/reschedule, pickup proof, warehouse receipt, inspection, simulated refund; original order remains delivered |
| Tracking interruption | Pass: real tracking worker publishes positions; stale timestamps are detected; closed delivery no longer exposes positions |
| Access boundaries | Pass: CSRF, customer role escalation prevention, cross-customer order/photo/tracking denial, unauthorized stock updates, wrong-courier delivery denial, unassigned job address redaction, disabled-account rejection, System Admin contact redaction |
| Audit and reporting | Pass: business events and stock movements recorded; audit row mutation rejected by database triggers; operational reports load |

Additional checks cover sold-out cart rollback, out-of-zone rejection, historical snapshot preservation after catalog edits, authenticated image uploads outside `public/`, invalid stock adjustments, failed worker metadata and successful recovery heartbeats.

The updated checks also cover seed-free installation, initial System Admin provisioning, server-side guest carts, guest-cart merging, customer cart isolation and cross-session persistence, admin-only product image upload, serving published images from private storage, and Buy Now preserving the existing cart.

## Browser checks

Command: `node tests/browser-smoke.mjs` with the development server running on `127.0.0.1:8080`.

**Result: 28 checks passed.**

- Six product illustrations render on desktop.
- Search filters the collection; product selection adds to the cart; the cart displays exact cash due.
- Price filtering and reset work; Buy Now presents only the chosen product at checkout on desktop and reaches a responsive checkout on mobile.
- Customer login and checkout render the structured delivery form.
- Admin overview, orders, catalog, returns and cash screens load.
- Staff overview, orders, inventory, movements and returns screens load.
- Express overview, orders, returns and cash screens load.
- System health, account access and audit screens load.
- Storefront and operations workspace fit a 390-pixel mobile viewport.
- No page JavaScript exceptions or failed resources were observed.

Screenshots are saved locally in `.runtime/`: `storefront-desktop.png`, `storefront-mobile.png`, `checkout-desktop.png`, `admin-workspace.png`, and `workspace-mobile.png`. Desktop and mobile storefront screenshots and the checkout screen were visually inspected.

## Other checks and limits

PHP syntax checks passed for the application, entry point, setup, seeds, workers and tests. JavaScript syntax checks passed. The served storefront returned HTTP 200. Re-running setup preserves seed data and skips applied migrations.

The browser checks exercise navigation, search, cart and checkout presentation; full state-changing workflows are verified through the HTTP API rather than every possible browser interaction. The browser test signs into demo accounts and may modify their saved carts. This is not a comprehensive accessibility, penetration or load audit. MySQL 8 and other browsers were not separately exercised; this run used MariaDB and Chrome.

Manual Apache/hosts configuration, HTTPS, service installation and Windows Task Scheduler changes were intentionally left for the user and are documented in [MANUAL_SETUP.md](MANUAL_SETUP.md). Worker scripts were executed during tests; no persistent background service or scheduled task was installed. Real payment, refund, courier, map, email and SMS integrations are outside the fictional prototype scope.

An existing legacy `crafts_n_hand` database was discovered during setup. The initial attempt added missing prototype tables and a migration record before encountering incompatible legacy user columns. Existing records were not overwritten or deleted. The finished app uses the dedicated `cnh_prototype` database. Details are recorded in the manual guide.
