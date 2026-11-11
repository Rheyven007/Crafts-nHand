# Crafts N Hand redesign handoff

## Redesigned screens

- **Customer storefront:** responsive home and collection, search/category/price/availability controls, best sellers backed by delivered-order data, product cards and details, cart, COD checkout, orders and receipt acknowledgement, delivery/return timelines, and tracking.
- **Customer account:** sign-in and customer signup with password confirmation, visibility controls, validation, and a 12-character minimum.
- **CNH Admin:** business overview, searchable orders, catalog and variants, returns inbox, and COD handover/reconciliation.
- **CNH Staff:** operations overview, order picking/packing, stock alerts, inventory movements, and return receipt/inspection.
- **CNH Express:** mobile-first route overview, confirmation and delivery queues, return pickups, handoff proof, cash collection, and COD handover.
- **System Admin:** service health, account access, and searchable audit explorer.

Shared responsive styles cover navigation, cards, buttons, forms, tables, badges, dialogs, focus states, and empty/error/success feedback. The established PHP/MySQL stack and business transitions are retained, with production guards added for demo login/seeding, tracking simulation, and incomplete delivery configuration. Product details show one photo because the current catalog stores one image per product.

## Private role preview

Preview access is not a production login bypass and does not reveal credentials. It is available only when the server is explicitly configured with `CNH_ENV=development` and `CNH_DEMO=true`, the user is on loopback, and the sign-in modal is open. Press **Ctrl+Alt+A** to reveal role-preview buttons. The server separately enforces the development and loopback checks. Production defaults disable this feature and block reserved `@cnh.demo` logins. Preview seed accounts receive randomly generated passwords by default.

## Verification performed for this handoff

- JavaScript syntax check passed.
- **33 browser checks passed** against a temporary local mock API, including hidden-by-default preview controls, no demo password in browser-rendered content, signup validation/password visibility, storefront search and filters, cart/checkout presentation, role navigation, mobile layouts, and no observed browser JavaScript/resource errors.
- A separate **mock-driven UI journey passed**: customer COD checkout → courier confirmation → staff pick/pack → courier delivery proof and COD collection → cash handover and reconciliation → customer receipt acknowledgement and return request → return approval → pickup → warehouse inspection → recorded refund outcome.
- Visually inspected the customer sign-in/signup dialogs.

These browser checks and the full journey used mocked endpoint responses; they do **not** validate PHP/MySQL behavior. PHP, MySQL, and MariaDB were unavailable in the editing environment, so the changed PHP endpoints, setup guards, and database-backed transitions could not be rerun here. Run `tests/acceptance.php` and `tests/browser-smoke.mjs` in the configured PHP/MySQL environment before deployment. The historical XAMPP results in `VERIFICATION.md` predate the latest production-hardening changes.

## Remaining deployment requirements and gaps

- Configure a real delivery zone and fee before accepting orders; checkout remains unavailable until both are set.
- Provision and validate a dedicated production database, PHP hosting, HTTPS, backups, least-privilege credentials, and scheduled workers.
- Tracking and route positions are simulated only in explicit local preview mode. A real courier/tracking integration is not connected.
- COD is the only payment option. Online payment is informational only; actual payment collection and electronic refunds are not integrated.
- Real map/geocoding, email, and SMS integrations are not connected.
- Product detail displays one image until the catalog/data model supports multiple product photos.
- Validate authorization, inventory constraints, COD reconciliation, and order/return state transitions against a staging database before launch.