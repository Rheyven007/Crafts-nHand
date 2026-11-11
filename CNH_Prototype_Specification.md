# Crafts N Hand Ecommerce Prototype Specification

**Version 0.2 · Proposal for business review · 8 November 2026**

## 1. Starting point and scope

Build the prototype as a framework-free application with HTML, CSS and vanilla JavaScript in the browser, a plain PHP JSON API and MySQL for persistence. Plain PHP is the proposed server language because the starter already uses PHP. The implementation will replace the CodeIgniter scaffold with the structure below.

The prototype demonstrates a complete purchase, cash collection, and return with temporary products and fictional customer data. It includes a mobile-friendly storefront and four role-specific workspaces. Proposed defaults are PHP currency (₱), one stock location, one delivery zone with a configurable flat fee, and a private demo with seeded accounts. The checkout displays **Cash on Delivery** as the sole selectable method and **Online payment coming soon** as informational text.

## 2. Roles and screens

| Role | Main screens | Allowed actions and scope |
|---|---|---|
| Customer | Store, product detail, cart, checkout, orders, tracking, return request | Search and order products, manage own addresses, cancel eligible orders, view own delivery and return events, acknowledge receipt, request eligible returns |
| CNH Admin | Business dashboard, catalog editor, returns inbox, COD report | Create, edit, publish and archive products and variants, review return requests, approve demo refund outcomes and reconcile courier cash |
| CNH Staff | Inventory, movements, pick and pack queue, return inspection | Record receipts and stock adjustments with reasons, pick and pack confirmed orders, receive returned goods, inspect and classify them |
| CNH Express | Confirmation queue, delivery jobs, pickup jobs, cash handover | Confirm or flag orders for clarification, claim delivery-ready jobs, update assigned deliveries and return pickups, submit proof and record cash collected |
| System Admin | Service health, account access, audit explorer | Manage demo roles and account status, monitor failures and stale tracking, filter audit records by actor, action, entity or date |

Enforce role permissions on the server for every action. Customers can access only their own orders. Express users see only the contact and address details needed for confirmation or an assigned job. System Admin sees operational metadata with sensitive fields redacted. Demo staff accounts are seeded, and public registration can create customer accounts only.

## 3. Catalog and checkout

Seed a small catalog with consistent placeholder images and stock across categories. Example items are a woven coaster set (₱180), a hand-painted tote (₱350), and a clay charm keychain (₱120). Include a color variant, a low-stock SKU and a sold-out SKU. Search, category filters, product details and variant availability are in scope.

The cart shows quantity, item subtotal, delivery fee and exact cash due. Checkout collects recipient name, phone, structured address, optional landmark and delivery notes. Validate the zone and stock before accepting an order. Save a snapshot of names, variants, prices, fees and address so later catalog or address edits preserve order history. Repeated submission of the same checkout must return the original order reference.

## 4. Order, stock and cash workflows

| Step | Owner | Result |
|---|---|---|
| Place order | Customer | Create order with **Awaiting confirmation**, reserve stock and show reference and amount due |
| Confirm order | CNH Express | Verify address, availability to receive and COD amount. If clarification is needed, log the reason and keep it in the queue |
| Prepare order | CNH Staff | Pick and pack reserved SKUs, then mark **Ready for dispatch** |
| Dispatch | CNH Express | Claim ready job, record handoff and mark **Out for delivery** |
| Deliver and collect | Assigned CNH Express | Record cash amount and delivery proof, then mark **Delivered**. Show a timestamped receipt event to the customer |
| Acknowledge receipt | Customer | Optional acknowledgement appears in the timeline. Courier proof completes delivery even if the customer takes no action |
| Reconcile cash | CNH Express and CNH Admin | Express submits a handover batch. Admin confirms the amount or opens a discrepancy with notes |

Available stock equals sellable on-hand stock minus reservations. Checkout reserves stock atomically, dispatch converts the reservation into a stock deduction, and eligible cancellation releases it once. Staff adjustments require a reason and cannot make available stock negative. Failed delivery keeps dispatched goods out of sellable inventory until staff verifies the warehouse handback.

Customers can cancel before packing starts. After that, cancellation goes to operations for handling. Unconfirmed orders expire after a proposed 24 hours. On failed delivery, Express records a reason such as unavailable recipient, refusal or incorrect address. Operations can retry or send the parcel back to the warehouse. Keep order status, cash status and return status separate. COD cash moves through due, collected and reconciled, with an exception state for discrepancies. A successful demo delivery requires the exact amount due and proof, such as a demo handoff code. Failed delivery records zero cash collected.

## 5. Returns and failed delivery handback

A delivered order can have a return request for selected items and quantities. The customer provides a reason and optional photo. The proposed demo window is seven days after delivery. Reject quantities above the eligible balance across open and completed requests.

1. **Requested → Approved or Declined.** CNH Admin reviews the request and records a reason.
2. **Approved → Pickup scheduled → Out for pickup → Picked up.** Express records pickup proof and exceptions. A missed pickup can be rescheduled.
3. **Picked up → Received at warehouse → Inspected.** CNH Staff records quantity and condition. Resalable units return to stock once. Damaged units are recorded separately.
4. **Inspected → Resolved.** CNH Admin records a simulated COD refund outcome and reference. The customer sees progress and the final outcome.

A failed delivery has its own **Returning to warehouse → Received at warehouse** path. It can use the same map and inventory inspection controls, with no customer refund when no cash was collected. Final business return eligibility, refund methods and failed-delivery fees require approval before launch.

## 6. Live map and timeline

The prototype proposes a simulated courier route with automatic position updates while a delivery, return pickup or warehouse handback is active. Label the map **Demo tracking** and show last update time. The same order page shows confirmed, packed, dispatched, delivered and customer-received events. A return page shows pickup and warehouse receipt events.

| Situation | Customer view |
|---|---|
| Awaiting confirmation or being packed | Order timeline and delivery address summary |
| Out for delivery | Moving courier marker, route, estimated arrival window and last update |
| Delivered | Delivered timestamp and optional **I received my order** action |
| Return pickup active | Return route, pickup status and last update |
| Return picked up or parcel returning to warehouse | Return progress with an explicit warehouse receipt milestone |
| Location stale or map unavailable | Last known position when available, clear stale indicator and text timeline |

Use fictional coordinates and authenticated tracking endpoints. Expose only the active order's marker and stop customer access to movement after the job closes. A production rollout would need a courier location source, map provider, retention policy, background location handling and service coverage decisions.

## 7. Additional prototype features

| Feature | What the demo shows |
|---|---|
| In-app notifications | Order confirmation, dispatch, delivery, pickup and return outcome |
| Operations queues | Filter by stage, assignment and age. Surface orders awaiting confirmation and overdue pickups |
| Stock alerts | Flag low-stock items and expose a searchable movement history |
| Business reporting | Order counts, failed deliveries, return volumes and outstanding COD totals |
| System monitoring | Database health, recent application failures, failed jobs and stale tracking feeds |
| Audit trail | Searchable, append-only records for role changes, catalog edits, stock movements, order changes, cash and return decisions |
| Help and accessibility | COD and returns help, keyboard navigation, visible focus, and status conveyed by text as well as color |

## 8. Proposed implementation design

Serve static pages and JavaScript modules from `public/`. Use `fetch()` for same-origin API calls. A plain PHP entry point dispatches explicit method and path pairs to handlers. Use PDO prepared statements with MySQL InnoDB, foreign keys and transactions. Keep credentials in server environment variables and point the web server's document root at `public/`. Use an SVG route with fictional coordinates and poll the authorized tracking endpoint every few seconds while the job is active.

### Proposed project structure

```text
crafts_n_hand/
  public/
    index.html             Storefront
    customer/              Cart checkout orders and returns
    admin/                 Catalog returns and COD reports
    staff/                 Inventory packing and inspection
    express/               Confirmation delivery and pickups
    system/                Monitoring access and audit
    assets/
      css/                 Shared styles
      js/                  Shared and screen-specific ES modules
      images/              Placeholder product images
    api/
      index.php            JSON API entry point
  app/
    config.php             Environment configuration
    database.php           MySQL PDO connection
    auth.php               Sessions and role checks
    routes.php             Method and path definitions
    handlers/              HTTP request handlers
    services/              Order stock cash and return rules
  database/
    migrations/            Versioned SQL schema changes
    seeds/                 Fictional products and demo data
  scripts/                 Setup seed and demo tracking scripts
  tests/                   Workflow and permission checks
  README.md                Setup and demo instructions
```

Store private evidence outside the public directory and serve it through authorized endpoints. Model users and roles, addresses, products and variants, inventory balances and movements, orders and line items, delivery jobs and events, position samples, return requests and items, cash collections and handover batches, notifications and audit events.

Centralize authorized state transitions. Commit inventory, order and audit changes together. Make dispatch, delivery proof, cash handover, return receipt and restock safe to retry. Use password hashing, session protections, CSRF checks and validated uploads. Record timestamp, actor, role, action, entity, result and relevant changes in audit events. Keep credentials and full customer contact details out of operational logs. Use fictional accounts, addresses, images and proofs throughout the demo.

## 9. Acceptance scenarios

| Scenario | Pass condition |
|---|---|
| Purchase end to end | One customer order moves through confirmation, packing, dispatch, delivery, acknowledgement and COD reconciliation |
| Last unit | Two customers check out the last unit concurrently and only one receives an order |
| Duplicate action | Repeated checkout, delivery or restock requests produce one business event and one corresponding balance change |
| Cancellation and expiry | Reservations release once and available stock updates |
| Delivery fails | Express records the reason, tracks handback and leaves cash uncollected. Staff inspection determines the stock outcome |
| Partial return | One item is approved, tracked, received, inspected and resolved while other items retain their delivered status |
| Tracking interruption | Stale position is identified and timeline remains usable |
| Access boundaries | Cross-account order requests and unauthorized role actions are denied even via direct endpoints |
| Audit and reporting | Stock, cash, order and return decisions can be traced to the correct actor and record |

## 10. Review decisions and later rollout

Confirm delivery zones and fees, when customers can cancel, who can reassign courier jobs, the return window and refund method, acceptable proof of delivery, and how cash is handed over. The demo uses the defaults in this specification until those decisions are made.

Once implementation is authorized, the proposed sequence is role access and seed data, catalog and checkout, inventory and COD fulfillment, tracking and returns, then end-to-end verification. Production work includes replacing placeholders, onboarding staff, connecting actual courier tracking, choosing a map provider, setting up backups and support, and validating business policies. Online checkout is a later phase.


## 11 Implementation prompt

Copy the paragraph below to authorize implementation after reviewing this document.

> Proceed with the Crafts N Hand prototype using this specification. Replace the CodeIgniter 4 scaffold with plain HTML, CSS and vanilla JavaScript, a framework-free PHP API and MySQL. Use the documented folder structure and configure the web root to serve only public files. Implement all five role workflows with fictional accounts and temporary products. Offer Cash on Delivery as the only payment option and show Online payment coming soon. Demonstrate order confirmation, packing, delivery and receipt, cash reconciliation, simulated courier tracking, failed-delivery handback and customer returns. Include inventory controls, notifications, monitoring and audit logs. Provide MySQL migrations, demo seed data and setup instructions. Run the acceptance scenarios and report any that could not be verified.
