## 1. Architecture
- [x] Record owner approval of PayPal-first modular hosted payment strategy.
- [x] Select Laravel 13 candidate compatible with verified CI PHP 8.3; author isolated bootstrap and Composer manifest (static CI pending).
- [ ] Resolve/review dependency lock, verify real framework boot and confirm actual Hestia PHP/FPM/MariaDB compatibility.
- [x] Author sandbox MariaDB baseline schema for order, stock, reservation, attempt, event, refund and fulfillment records.
- [x] Verify baseline schema against isolated MariaDB 11.8.9 (run 47666524095, explicit pass).
- [x] Author sandbox order reservation/cancellation repository and integration tests (CI pending).
- [x] Verify sandbox order repository tests including contention (run 47677196605).
- [x] Author sandbox payment intent persistence, provider binding, capture recording, generation fence and integration tests (CI pending).
- [x] Verify sandbox payment repository tests (run 47677538307, explicit integration pass).
- [x] Author synthetic sandbox fresh-capture settlement with atomic stock, fulfillment queue, notification intents and integration tests (CI pending).
- [x] Verify synthetic sandbox settlement tests (run 47684307805).
- [ ] Implement real eligibility services, trusted payment orchestration, expiry/reconciliation, refund and fulfillment transactions.
- [ ] Implement provider-neutral interface and PayPal Orders v2 sandbox adapter.
- [x] Author sandbox-only payment state model, initial capture/retrieve port and proposed persistence design (verification pending; full persistence and adapter remain open).
- [x] Pass initial payment domain tests on the dedicated local runner (run 47622111538).
## 2. Security and checkout
- [x] Author immutable server-side USD quote model and negative tests (not connected to checkout; CI pending).
- [x] Verify order quote tests in local CI (run 47622408418).
- [ ] Integrate trusted catalog, shipping and tax services.
- [ ] Implement server totals, shipping eligibility, order ownership, CSRF and idempotent capture.
- [ ] Implement signature-verified webhook ingestion, deduplication, reconciliation and refund handling.
- [ ] Implement secure credential configuration, administrative MFA, auditing and redaction.
- [ ] Preserve approved storefront design and accessible guest checkout; review Unslop Anything.
## 3. Acceptance
- [ ] Run automated mock tests for tampering, duplicate/out-of-order events, failures, timeouts and inventory races on dedicated local runners.
- [ ] Verify PayPal sandbox end-to-end, cancellation, capture, refund and reconciliation in private staging.
- [ ] Verify Hestia security, backups, PCI eligibility and shipping restrictions.
- [ ] Obtain explicit owner acceptance before production credentials, live checkout or deployment.
