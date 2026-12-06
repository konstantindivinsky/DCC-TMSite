# DCC-TMSite development progress

## Baseline
- Draft PR #1, feature/storefront-mvp.
- Previous verified CI: commit ab948416b07b41cd81cd162ee1a9f20ede1c73f3, run 47617217285, success; artifact query returned zero.
- Storefront remains a non-transactional preview. No deployment or live checkout.

## Current increment
- Added sandbox-only immutable payment attempt/state model and authenticated-provider observation contract.
- Added initial provider-neutral capture/retrieve interface and CLI negative/duplicate/ambiguity tests.
- Documented proposed MariaDB persistence and concurrency/outbox design. No migration or Laravel installation yet.
- CI will lint and exercise domain tests on the existing dedicated local runner; results pending.
- OpenSpec task gates intentionally remain open until their complete acceptance criteria are demonstrated.

## Next
Verify current CI; resolve failures. Confirm Hestia PHP/MariaDB and maintained Laravel compatibility without changing hosting settings. Implement persistent records and race-safe application services, then sandbox-only PayPal adapter. No live credentials, payment capture, deployment, or customer data until appropriate acceptance gates.
