## Why
The owner requires an employee-accessible order fulfillment backend for a small made-to-order fragrance business. New paid orders must notify staff, support acceptance, production, packaging and shipping, and notify the customer with tracking on completion.

## What Changes
- Provide a searchable order queue, detail view and authorized status transitions.
- Separate operational progress from verified payment, refund and dispute state.
- Record carrier, tracking number, shipment time and responsible employee; complete operational fulfillment when handed to the carrier, not when delivered.
- Send reliable new-order notifications to configured staff and shipment notifications to customers using a durable mail outbox.
- Preserve audit history and least-privilege employee access.

## Capabilities
### New Capabilities
- `order-fulfillment`: staff order management, production workflow, shipping and transactional email.

## Impact
Order/payment persistence, stock reconciliation, admin authentication and roles, customer order views, email provider configuration, Hestia cron/worker and CI. No live orders, messages or deployment authorized by this specification.
