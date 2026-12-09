# Project rules
- Hestia PHP hosting; do not require a persistent Node service or Docker. Do not change Hestia global settings.
- OpenSpec spec-driven changes: proposal, design, delta specs, tasks; validate before archive. Never mark an unverified gate complete.
- Apply Unslop Anything (https://github.com/erkamyaman/unslop-anything); read its installed skill, review running site and chart, run detector. Preserve the approved industrial / off-white catalog aesthetic. No fake ratings, scarcity, unapproved guarantees, or unsupported product claims.
- Dedicated self-hosted runner label dcc-tmsite only. Never run untrusted PR code or upload artifacts, reports, caches, screenshots or SARIF. Do not deploy or enable live checkout without explicit approval.
- All preview product data is illustrative. No personal data, credentials or private research assets in public Git.

- Approved payment direction: PayPal Orders v2 first, hosted approval and server-side capture; modular adapters for future providers. No card collection/storage, no live payments without acceptance. Follow openspec/changes/add-modular-payments. Prefer a maintained PHP framework for transactional backend; no WordPress.

- Owner requirement: routine product addition, editing, publication, hiding and removal must be easy from the browser admin, with no code edits or database commands. Follow openspec/changes/manage-product-catalog; archive historical products and protect existing orders/reservations/payments.

- Owner requirement: order fulfillment backend for administrators and employees, new paid-order staff email, New → Accepted → In production → Packaging → Ready to ship → Shipped/Completed, carrier/tracking entry and customer shipment email. Follow openspec/changes/manage-order-fulfillment; keep financial state separate, audit changes and use test mail only until authorized.

- Owner requirement: nondestructive versioned upgrades, encrypted portable backups and safe fresh-server restoration without historical email replay. Follow openspec/changes/manage-upgrades-backups-recovery. Restore mode must fail closed before data import and worker startup; quarantine all restored outbound jobs, preserve event/delivery deduplication, reconcile old-backup gaps, fence source and require explicit cutover/new-event activation. Never auto-resend historical orders or enable external effects on restore.
