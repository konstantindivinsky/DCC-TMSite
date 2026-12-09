## Context
Hestia-native PHP hosting; Laravel is preferred for the transactional backend, subject to a compatibility gate. The existing PHP storefront remains a preview. PayPal first; no WordPress or persistent Node runtime.

## Goals / Non-Goals
Provider-neutral orders, hosted payment approval, auditable settlement, safe retry and migration. No local card collection, storage, legacy payment buttons, live transactions or auto-deployment.

## Decisions
- Gateway adapter exposes create, retrieve, capture, refund and verify/normalize event operations where supported. Persist provider, environment, provider order/capture/refund IDs, amounts and status. Historical transactions always use original provider.
- Server computes immutable totals in integer minor units from current product, shipping and tax data. Validate eligible ground shipping and reserve inventory before creating payment. Never trust browser totals or return URL as payment evidence.
- Bind approval to authenticated checkout session or unguessable guest order token, validate order ownership, CSRF-protect browser mutations, use provider idempotency keys, database unique constraints and transactions. Capture server-side and verify final provider state, currency, amount and merchant identity before fulfillment.
- Verify webhook authenticity, deduplicate events and reconcile out-of-order notifications against authoritative provider state. Ambiguous capture results enter reconciliation; no blind duplicate capture. Release expired reservations safely; do not fulfill pending/failed payments.
- Sandbox is default; live enablement requires explicit owner approval, isolated credentials and documented acceptance. Credentials encrypted or supplied via protected configuration outside public root; redact logs. Admin configuration requires MFA, least privilege and audit trail.
- Future Stripe/Square/other hosted adapters share lifecycle; switching default affects new orders only. Refunds and disputes remain linked to original provider. No speculative gateway implementations.
- Maintain approved Signal Retail UX and Unslop Anything review; checkout clearly explains external handoff and return states. No fake guarantees or unsupported payment logos.
- CI uses only existing dedicated self-hosted runner labels; no artifact/cache/report uploads. Test with mocks and sandbox in controlled staging; never place secrets in public Git.

## Risks / Trade-offs
Hosted checkout reduces card exposure, not all PCI/security duties. Guest returns, failed captures, delayed events, inventory races and processor outages require testing. Confirm actual Hestia PHP/database compatibility, account eligibility, payment terms, applicable PCI requirements and shipping restrictions before live launch.
