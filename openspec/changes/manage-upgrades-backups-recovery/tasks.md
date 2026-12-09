## 1. Architecture and installer
- [x] Record owner requirements for nondestructive updates, portable restoration and zero historical email replay.
- [ ] Implement versioned migration/release manifest and separated persistent storage; verify Hestia-compatible privilege model.
- [x] Author initial private installation-local dispatch gate with generation rotation, separate channel enablement and fake callback tests (CI pending).
- [x] Verify initial recovery gate fake-callback tests (run 47674035606).
- [ ] Verify cross-process fencing; integrate installer, trusted bootstrap, privileged activation and all external dispatch boundaries.
- [x] Author additive business-event/notification ledger schema, transactional intent service, fake dispatch seam and restore-quarantine integration tests (CI pending).
- [x] Verify notification ledger tests (run 47677196605, explicit integration pass).
- [ ] Integrate trusted event generation, payment/fulfillment transitions, recipient resolution, restore and transport boundaries.
## 2. Maintenance workflows
- [ ] Implement authenticated encrypted consistent backup/export, validation, key recovery and retention.
- [ ] Implement safe isolated restore, compatibility checks, archive security, data/media validation and quarantine of restored jobs.
- [ ] Implement manually approved upgrade, checkpoint, recovery/rollback and maintenance history.
- [ ] Implement admin-only step-up maintenance UI, reconciliation review and separate explicit activation of new side effects.
- [ ] Document source fencing, final backup, old-backup reconciliation, host-specific configuration and single-active-instance cutover.
## 3. Acceptance
- [ ] Verify upgrade of populated fixture data without data loss or notification creation.
- [ ] Restore full historical fixture dataset on fresh isolated target, run migrations/restarts/workers/webhook replay and assert zero historical outbound mail/payment/refund/fulfillment calls.
- [ ] Verify pending/failed/ambiguous restored jobs stay quarantined even after activation; a new eligible order and shipment each generate only their own notification intents.
- [ ] Exercise interrupted restore, invalid archive, incorrect key, incompatible version, failed upgrade, duplicate activation and unauthorized access.
- [ ] Verify media and data integrity, employee access/MFA recovery and historical order/tracking/notification records on a replacement Hestia test environment.
- [ ] Obtain owner acceptance before live deployment; never send real emails or execute live payment actions during acceptance tests.
