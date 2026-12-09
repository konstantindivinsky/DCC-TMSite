# Sandbox notification ledger

Apply candidate schema 002 after 001 only in isolated test environments. No backfill or triggers. Event identity is one order plus event type; initial release assumes one shipment per order. Unique intent identity is event, notification type and stable logical recipient key. Database foreign key binds intent generation to original event generation. No actual addresses or message contents are stored by this increment.

The trusted future payment/fulfillment service must record events only for genuine new authorized transitions, under its order lock and in its own transaction. Never invoke record on restore, migration, startup or historical scans. Duplicate events must not create new recipient intents, even after activation. The existing domain/payment/fulfillment state, order eligibility, recipient lookup and authenticated current generation must be integrated before enabling real delivery.

The initial test seam claims pending work using a committed conditional update, executes a fake callback under the local dispatch fence, and records sent or ambiguous. Crashes can leave sending; these are never automatically eligible for retry. Restore must close the gate and drain workers before importing data, then quarantine all pending, sending and ambiguous rows without modifying sent history or assigning a new generation. No automatic catch-up. Production transport, bounded timeout, provider evidence, failure reconciliation, permissions, recipient PII protection, retry policy and full restore tests remain open. Single-host fence is not source-host shutdown.

Tests use synthetic orders and fake callbacks on a disposable MariaDB socket. No email or payment calls.
