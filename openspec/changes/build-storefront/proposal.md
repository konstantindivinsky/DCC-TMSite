## Why
Build the approved industrial storefront as a safe, locally reviewable first increment. The site must support an easy product discovery and cart journey while avoiding unapproved commercial claims.

## What Changes
- Responsive home, catalog, product detail, discovery kit, about, support, cart and checkout preview.
- Session-backed cart and server-calculated preview totals.
- Hestia deployment documentation and dedicated local-only CI.
- OpenSpec and Unslop Anything review workflow.
- Live payments, durable orders, accounts, email and actual product assets are explicitly deferred pending acceptance.

## Capabilities
### New Capabilities
- `storefront-preview`: branded browsing and session cart with safe checkout preview.
- `local-ci`: dedicated self-hosted validation without artifact uploads.

## Impact
PHP 8.3+ document root, no additional runtime dependencies. No external transactions or deployment.
