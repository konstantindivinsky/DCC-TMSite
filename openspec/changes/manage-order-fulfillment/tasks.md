## 1. Architecture and persistence
- [x] Record owner requirements for staff notifications, order queue, production stages, tracking and completion email.
- [ ] Define operational stage, audited transition, shipment and notification outbox persistence compatible with existing commerce schema.
- [ ] Implement guarded transactional stage and shipment services, idempotency and payment eligibility checks.
## 2. Admin and customer experience
- [ ] Implement individual admin/employee roles and MFA-protected order queue, detail, search, filters and stage actions.
- [ ] Implement shipment confirmation form with carrier/tracking validation and safe links.
- [ ] Implement customer-accessible order status and tracking with scoped ownership checks.
- [ ] Add internal notes, stage timestamps, exception handling and print-friendly packing slip.
## 3. Notifications
- [ ] Implement unique staff new-order and customer shipped email intents in order/shipment transactions.
- [ ] Implement configured SMTP transport, site-user worker, retry/backoff, audit and visible failure handling; fake transport default in sandbox.
- [ ] Author branded transactional templates and verify recipient configuration and sender authentication in staging.
## 4. Acceptance
- [ ] Test authorized/unauthorized transitions, stale versions, payment holds, repeated events, tracking validation, atomic outbox and mail failure behavior.
- [ ] Demonstrate complete New-to-Completed workflow with separate employee account and fake mail transport.
- [ ] Review desktop/mobile admin UX, accessibility and Unslop Anything.
- [ ] Obtain explicit approval before enabling actual email, customer traffic, or live shipment/payment processing.
