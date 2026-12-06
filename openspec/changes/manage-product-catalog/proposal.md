## Why
The owner requires easy addition and removal of products from the administrative backend, without editing source files or managing a general-purpose CMS.

## What Changes
- Add authenticated, browser-based product management with create, edit, duplicate, publish, unpublish, archive and restore.
- Replace hard-coded preview catalog data with a persistent catalog before production.
- Preserve historical order and payment records; never reuse sold-product SKU identities or silently alter historical prices.
- Support product photography, fragrance attributes, collections, display order, and inventory visibility.
- Require explicit publication and safe handling of existing carts, orders and reservations.

## Capabilities
### New Capabilities
- `catalog-management`: administrative catalog lifecycle and storefront synchronization.

## Impact
Catalog schema/repository, admin interface, storefront routing, quoting, stock management, media security, audit logs and local CI. No deployment or actual product publication authorized by this proposal.
