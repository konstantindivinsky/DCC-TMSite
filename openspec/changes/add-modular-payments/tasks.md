## 1. Architecture
- [x] Record owner approval of PayPal-first modular hosted payment strategy.
- [ ] Confirm Laravel/PHP/MariaDB compatibility in Hestia and select maintained versions.
- [ ] Define persistent order, reservation, payment, refund and event records and state transitions.
- [ ] Implement provider-neutral interface and PayPal Orders v2 sandbox adapter.
- [x] Author sandbox-only payment state model, initial capture/retrieve port and proposed persistence design (verification pending; full persistence and adapter remain open).
- [ ] Pass payment domain tests on the dedicated local runner.
## 2. Security and checkout
- [ ] Implement server totals, shipping eligibility, order ownership, CSRF and idempotent capture.
- [ ] Implement signature-verified webhook ingestion, deduplication, reconciliation and refund handling.
- [ ] Implement secure credential configuration, administrative MFA, auditing and redaction.
- [ ] Preserve approved storefront design and accessible guest checkout; review Unslop Anything.
## 3. Acceptance
- [ ] Run automated mock tests for tampering, duplicate/out-of-order events, failures, timeouts and inventory races on dedicated local runners.
- [ ] Verify PayPal sandbox end-to-end, cancellation, capture, refund and reconciliation in private staging.
- [ ] Verify Hestia security, backups, PCI eligibility and shipping restrictions.
- [ ] Obtain explicit owner acceptance before production credentials, live checkout or deployment.
