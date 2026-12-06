# Payment persistence design — candidate schema authored

Target: maintained Laravel/PHP and MariaDB on Hestia, pending compatibility verification. A candidate fresh sandbox schema exists at `database/schema/001-commerce-sandbox.sql`; no migration has been applied to Hestia. The new pure PHP payment domain is independent of the framework and deliberately unreachable from public preview routes.

## Proposed records

- Orders: immutable server-calculated line items, currency (USD initially), subtotal, shipping, tax, total; guest ownership token hash; order and fulfillment states. No card data.
- Order lines: SKU, quantity, unit price, name snapshot. Keep catalog changes from modifying a placed order.
- Reservations: order/stock identifiers, quantity, expiry and state. Reserve and release under database transactions and row locks.
- Payment attempts: order ID, provider, environment, merchant identifier, immutable expected amount/currency, provider order ID, capture ID, stable create/capture idempotency keys, state and timestamps. Unique provider/environment/order ID and provider/environment/capture ID; do not replace historical provider.
- Payment events: unique provider/environment/event identifier, verified receipt time, normalized type, processing state and minimal safe audit metadata; no full webhook payload in logs.
- Refunds: attempt ID, provider refund ID, expected amount/currency, provider status and idempotency key. Cumulative verified refunds cannot exceed captured amount.
- Fulfillment outbox: unique fulfillment command per order; write within the same transaction as verified capture and inventory transition. Worker retries must not duplicate fulfillment.

## Transactions and reconciliation

Persist provider operation intent and idempotency key before making a network call; do not hold a database lock over the network. After an authenticated provider response, lock the order and payment records, reload current state and verify the complete expected identity. Treat uncertain operations as reconciliation-required, not failed; retrieve authoritative provider state before retry. Enforce uniqueness across orders at the database layer. If a late capture arrives after stock expiry or another capture, quarantine for manual reconciliation rather than shipping automatically. A completed capture is not in itself permission to fulfill: ownership, stock, shipping, refund/dispute state and outbox uniqueness remain separate gates.

Never mutate captured payment identity on gateway switch. Refunds and disputes require their own state model and authorized operations. Authenticated webhook notifications trigger a lookup; unverified notifications cannot change state. Sandbox only until explicit live acceptance.

## Verification and limits

Run `bash tests/mariadb-schema.sh` on an unprivileged dedicated runner with MariaDB server/client binaries available. It creates a temporary private data directory and Unix socket, disables TCP and deletes only its own temporary directory. It never uses an installed service or applies changes to Hestia. Missing binaries or a root runner fail the required integration gate. Baseline schema verified on MariaDB 11.8.9 in run 47666524095. SQL constraints cover monetary consistency, provider identity binding, duplicate provider identifiers, sandbox-only records and stock bounds. Application-layer locks, line aggregation, reservation quantity consistency, cumulative refund limits, fulfillment authorization and concurrent operations still require implementation and tests. The schema is a baseline candidate, not a Laravel migration or approved deployment procedure.

## Initial order repository

SandboxOrderRepository creates a server-quoted order, line snapshots and stock reservations in one transaction; conditional stock updates lock in SKU order. Guest credentials are randomly generated and only their SHA-256 hash is stored. Cancellation requires matching guest credentials and an order lock, and refuses any payment attempt (including pending create intent); repeated cancellation is a no-op. Every future payment-intent operation must take the same order lock. No expiry worker, retry/idempotent order creation, shipping eligibility or public route yet. Integration tests use the disposable socket-only database and two independent PHP workers competing for the last stock unit. CI for this increment remains pending.

## Outstanding

Framework/environment compatibility, migrations, DB integration and race tests, hosted order creation, actual PayPal HTTP adapter, webhook authentication, refund and dispute handling, secure admin, tax/shipping rules, end-to-end sandbox and Hestia staging remain open. No real orders or external calls are introduced by the current domain module.

## Initial payment intent repository
Additive candidate schema 003 binds new sandbox payment intents to the original installation generation; historical rows remain NULL and blocked. SandboxPaymentRepository serializes on the order, checks guest ownership and reservation validity before the first intent, persists stable create/capture keys, binds verified provider order identity, and records validated capture observations without downgrading captured state. No network call or fulfillment action occurs; captures remain held for reconciliation until the separate eligibility/stock/fulfillment transaction is implemented. Existing intents are never automatically replaced or retagged. A returned intent is not permission to retry provider operations. Trusted bootstrap, adapter verification, capture claims, safe retries, cross-generation manual reconciliation, refund/dispute and notification integration remain open. CI pending for this increment.

## Sandbox settlement seam
Candidate schema 004 binds new fulfillment outbox work to the original generation; historical rows remain NULL. The synthetic-only settleFreshSandboxCapture method validates a fresh authenticated observation and, when a trusted eligibility result is true, verifies the order and stock reservations under lock and atomically consumes stock, marks paid/queued, inserts one fulfillment intent and records notification intents. Late, ambiguous, ineligible and old-generation work is held or blocked; duplicate capture does not repeat effects. The eligibility argument is a test seam, NOT a shipping/dispute/refund authorization implementation. No network calls, worker dispatch, public checkout or actual customer notifications. A database failure can roll back capture recording; the caller must hold and retrieve authoritative evidence before retrying, not recapture. Real eligibility, trusted orchestration, reconciliation, dispatch and concurrent settlement verification remain open. CI pending.
