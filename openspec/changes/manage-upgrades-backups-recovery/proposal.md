## Why
The owner requires non-destructive software upgrades, complete portable backups and recovery onto replacement Hestia servers. A previous WordPress migration replayed historical customer order confirmations; preventing historical notification replay is a mandatory release gate.

## What Changes
- Separate versioned application releases from persistent store data and host configuration.
- Provide administrator-controlled upgrade, backup, verification, restore and migration workflows.
- Preserve historical orders, payment references, notification ledger, idempotency keys, media and business configuration.
- Enforce fail-closed external side-effect isolation before any restore or migration, including workers and webhooks.
- Require explicit reviewed cutover and separate activation of new transactional notifications; quarantine all restored pending/ambiguous work.

## Capabilities
### New Capabilities
- `store-recovery`: nondestructive upgrades, portable encrypted recovery and notification-safe migration.

## Impact
Installer, persistence/migrations, media, authentication, administrative UI, payment reconciliation, mail/worker dispatch, Hestia compatibility, release signing and dedicated local CI. Specification only; no deployment, external messaging, server changes or destructive operation authorized.
