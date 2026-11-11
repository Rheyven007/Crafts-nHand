# Crafts N Hand — Monochrome edition

This edition replaces the customer-facing visual system with a modern white-and-black storefront and adds the core commerce improvements described below. Existing Admin, Staff, Express, System Admin, inventory, cancellation, delivery and return workflows remain in place.

**This is a source-code upgrade, not a deployed or production-certified service.** See `FEATURE_STATUS.md` for the exact scope, including recommendations that still require development or external services. No payment provider, courier, real business policy, or real product photograph has been invented.

## Installation / upgrading an existing database

1. Back up your existing application, private configuration, uploaded images, and database. Test the upgrade on a staging copy first. Do not unzip directly over a live store.
2. Keep the existing PHP 8.2+/MySQL or MariaDB stack described in `MANUAL_SETUP.md`. Serve only `public/` over HTTPS. PHP extensions: PDO MySQL, mbstring, fileinfo, JSON, sessions; curl is also required for the acceptance tests.
3. Restore your private database settings through environment variables or `app/config.local.php`. That private file and all old sessions/browser profiles are intentionally excluded from this distributable. Preserve your existing `storage/products/` and return-evidence files when deploying an upgrade.
4. Run `php scripts/setup.php` against the staging database. Migration `006_commerce.sql` adds the new tables/columns without deleting existing business records. Existing migrations are skipped when already recorded in `schema_migrations`. MySQL DDL is not fully transactional: if migration fails, restore the staging backup and investigate before retrying.
5. Copy `app/commerce-config.local.example.php` to `app/commerce-config.local.php` and configure real support details, approved policies, service coverage, and the canonical HTTPS URL. Keep this file outside `public/` and source control. Environment-variable equivalents are in `app/commerce-config.php`.
6. Continue to set the existing delivery zone and baseline fee in `app/config.php` / `CNH_DELIVERY_ZONE` and `CNH_DELIVERY_FEE_CENTAVOS`. Set the new **city/barangay coverage table** too. Its fee overrides the baseline at checkout. For each area, `fee` is in centavos and `min_days`/`max_days` are delivery days after dispatch; preparation time is separate.
7. In production, checkout requires published privacy, terms, and return policy text plus valid coverage. In explicit development demo mode, the sample Manila area is available for testing.
8. In Admin → Catalog, use the existing main-image uploader and the new **Product storytelling & galleries** editor to add materials, dimensions, care, maker, preparation time, and up to 10 additional photos. Gallery photos are stored privately and served only for published products (or authenticated Admin). Replace sample images before selling real goods.
9. Test the full path: guest/customer checkout → courier confirmation → packing → dispatch → COD collection → cash handover → return inspection → refund recorded → refund paid. Verify support tickets and account ownership restrictions as well.
10. Admin can import up to 300 CSV catalog rows atomically (new products are drafts, stock remains zero). Inventory exports protect spreadsheet cells from formula injection. Variant editing includes the low-stock threshold.
11. Deploy only after the staging checks pass. Keep a code-and-database backup together for rollback; the schema adds fields used by the new code.

## Email setup

The app writes transactional messages to `mail_outbox`; it does not send mail during an HTTP request.

- Configure an authenticated host mail transfer agent that works with PHP `mail()`.
- Set `mail_enabled=true`, a valid `mail_from`, and an HTTPS `base_url` in the private commerce config (or their environment equivalents).
- Schedule `php scripts/send-mail.php` every minute, alongside the existing expiry worker.
- The worker handles queued messages and back-in-stock alerts. Transport failures retry up to five attempts. Failed rows need operator review. A successful `mail()` result means transport acceptance, **not inbox delivery**; delivery/bounce webhooks are not implemented.
- Password reset and guest-order recovery remain unavailable until email is enabled and the HTTPS base URL is configured. Links expire after 30 minutes, use hashed tokens, and are single-use. Password changes invalidate other sessions through an account version check.
- Guest checkout uses a separate guest record, never signs a shopper into an existing account based only on an entered email, and keeps order access in that browser session. Email recovery requires the matching order reference and contact email. Guest-account conversion is not implemented.

## Important behavior

- COD remains the only payment method. Online payment and courier providers are **not connected**.
- Return resolution establishes an approved refund amount. Admin must separately record Pending, Failed, or Paid, with a payment reference. Mark Paid only after confirming an actual transfer. The app does not send money.
- Customer order summaries can be printed or saved as PDF through the browser. They are explicitly **not tax invoices or proof of payment**.
- Reviews require a delivered purchase and remain private until Admin approves them.
- Wishlist items are stored in the browser and synchronized with a signed-in customer account.
- Product pages have shareable hash routes and a server-rendered `product.php?id=ID` URL with product metadata and structured data. `sitemap.php` uses the configured canonical HTTPS base URL. Submit that URL to your search platform; no indexing guarantee is implied.
- Product search/sorting is client-side. Orders can load older pages of 50; filtering currently applies to loaded records. Large-catalog and server-filtered history work remains in the status checklist.
- Product specifications describe personalization options; they do not collect or price custom production requests.

## Verification in this editing environment

- JavaScript syntax: passed.
- PHP source parsing for PHP 8.2 syntax: passed using `php-parser` (not PHP execution).
- 17 DOM interaction checks with mocked responses: passed initially; see `MODERN_VERIFICATION.md` for the final test record.
- A browser test harness is supplied, but browser rendering was blocked by the environment. Desktop/mobile screenshots and visual layout were **not** validated in this edition.
- PHP/MySQL integration tests could not run because the runtime is absent. The acceptance suite has been extended for the new commerce features and must run in staging.

## Tests

From the project root:

```sh
node --check public/assets/js/app.js
npm install
npm run test:dom
npm run test:browser
php tests/acceptance.php
```

The Node tests use isolated in-memory mock data, never real payments. `test:browser` needs a local Chromium installation; set `CNH_CHROME` to its executable. The PHP suite creates and deletes its own disposable `cnh_test_*` database and needs the corresponding database permissions. Do not point it at a production service. The older `tests/browser-smoke.mjs` is retained as a legacy reference and is superseded by `tests/modern-browser.cjs` for this edition.

## Project files

- `public/assets/css/modern.css`: monochrome design system and responsive layouts.
- `public/assets/js/app.js`: existing operational UI plus the new commerce section.
- `app/services/commerce.php`: guest accounts, recovery, profile, galleries/specifications, wishlist, reviews, support, refund tracking, reports, receipts.
- `app/commerce-config.php`: configuration defaults and private override loading.
- `database/migrations/006_commerce.sql`: additive schema update.
- `scripts/send-mail.php`: queued notification and restock-alert delivery.
- `public/product.php`, `public/sitemap.php`: product metadata and discovery routes.

Earlier prototype specifications and verification documents describe historical behavior. This file and `FEATURE_STATUS.md` take precedence for the monochrome edition.
