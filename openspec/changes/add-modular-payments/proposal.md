## Why
The owner approved PayPal as the initial processor and wants the ability to replace or supplement it later without rebuilding commerce. Keep payment card entry off the Hestia application and avoid WordPress/plugin complexity.

## What Changes
- Establish a server-owned order and provider-neutral payment lifecycle.
- Implement PayPal Orders v2 in sandbox first, using provider-hosted approval and server-side capture.
- Retain provider identity on every historical transaction; support future adapters without rewriting orders.
- Gate live transactions on explicit acceptance, security review, eligible shipping and verified configuration.

## Capabilities
### New Capabilities
- `payment-gateway`: modular hosted payment processing and safe reconciliation.

## Impact
Future PHP/Laravel and MariaDB commerce backend, checkout, admin configuration, fulfillment and local CI. No live payments, secrets, or implementation in this specification-only change.
