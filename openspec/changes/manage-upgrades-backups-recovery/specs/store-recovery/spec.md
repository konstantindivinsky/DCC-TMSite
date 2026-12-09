## ADDED Requirements

### Requirement: Nondestructive versioned upgrades
The system SHALL support authorized manual updates with versioned migrations, preflight validation, a verified recovery checkpoint and a documented recovery path without resetting persistent business data.

#### Scenario: Upgrade a populated store
- **WHEN** an authorized administrator applies a compatible verified release
- **THEN** products, media, customers, accounts, orders, payment references, stock, fulfillment and notification history remain intact and no historical notifications are generated.

#### Scenario: Upgrade fails
- **WHEN** an update or migration fails
- **THEN** the system remains in safe maintenance mode and provides a validated recovery or compatible repair procedure without silently deleting business data.

### Requirement: Complete encrypted portable backup
The system SHALL create an authenticated encrypted, versioned, consistent backup of persistent store data, media, necessary recoverable key material and durable event and notification history, with independent recovery credentials and integrity verification.

#### Scenario: Export and verify a backup
- **WHEN** an authorized administrator creates a backup
- **THEN** the system records its recovery point and version, protects the archive outside the web root and verifies its integrity without exposing secrets or customer records to GitHub.

### Requirement: Fail-closed isolated restoration
The system SHALL restore a compatible backup into a clean isolated target with a persistent target-local recovery gate that imported data cannot override, disabling external effects before any import, migration or worker startup.

#### Scenario: Restore on a replacement server
- **WHEN** an administrator restores a verified backup to a fresh installation
- **THEN** historical data, identifiers, media and notification history are recovered without executing email, payment, refund, fulfillment or other external actions.

#### Scenario: Restore interrupted or incompatible
- **WHEN** archive validation or restoration fails or the application restarts mid-recovery
- **THEN** external effects remain disabled and the partially restored target cannot accept production orders.

### Requirement: No historical notification replay
The system SHALL generate notifications only from explicit eligible business transitions, preserve historical event and delivery identities, and quarantine restored pending, failed, retryable and ambiguous dispatch work rather than replaying it.

#### Scenario: Restore completed historical orders
- **WHEN** orders with previously sent confirmations and shipment messages are restored, migrated or read
- **THEN** no new confirmation, shipment or staff notification is created or transmitted.

#### Scenario: Restore pending or ambiguous messages
- **WHEN** a backup contains unsent, failed, retryable or potentially delivered notifications
- **THEN** those messages remain quarantined across activation and worker restarts until an authorized operator reviews and explicitly approves individual eligible recovery actions.

#### Scenario: Historical provider webhook replay
- **WHEN** a previously processed provider event is received after migration
- **THEN** historical identities and deduplication prevent a duplicate business transition or notification.

### Requirement: Explicit single-instance cutover
The system SHALL require reviewed reconciliation and single-active-instance cutover before enabling production order acceptance, with separate explicit activation of new-event email and other external integrations.

#### Scenario: Activate a verified recovered store
- **WHEN** the administrator confirms source fencing, data integrity, provider reconciliation and explicitly enables new-event notifications
- **THEN** genuinely new eligible orders and shipments can generate their normal notifications while all historical restored dispatch work remains quarantined.

#### Scenario: Restore an outdated backup
- **WHEN** events may have occurred after the backup recovery point
- **THEN** the system reports the uncertainty and requires reconciliation instead of replaying historical or ambiguous external actions.

### Requirement: Recovery access and audit
The system SHALL restrict backup, restore, update and activation actions to authorized step-up authenticated administrators and record maintenance operations without logging secrets.

#### Scenario: Employee attempts a restore
- **WHEN** a fulfillment employee without maintenance permission attempts to restore or activate a backup
- **THEN** the operation is denied without exposing backup data or changing system state.
