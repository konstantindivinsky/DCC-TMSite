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

## Checkpoint following c960979
- Verified run 47622111538 success on dcc-ci-dcc-tmsite-01, dedicated self-hosted labels; zero artifacts returned. Initial payment domain tests, OpenSpec and Unslop validation passed.
- Added immutable order quote calculations with integer cents, trusted catalog prices, bounded quantities, unavailable SKU rejection and order-line snapshots. Tests include malformed carts, negative charges and catalog mutations. CI pending for this increment.
- No public route, real order, tax or shipping provider, database or payment endpoint enabled. Quote inputs for shipping/tax are server-only contracts, not actual rate/eligibility integrations.
- Next: verify CI, implement MariaDB schema/migration and transaction tests in an isolated environment; confirm Laravel/Hestia compatibility. No production deployment.

## Checkpoint following afc4f69
- Verified run 47622408418 success on dcc-ci-dcc-tmsite-04 with self-hosted labels and zero artifacts; order quote, payment state, OpenSpec and Unslop checks passed.
- Authored initial sandbox-only InnoDB commerce schema with foreign keys, amount checks, unique provider identifiers and an isolated socket-only MariaDB test harness. CI pending; if the runner lacks MariaDB binaries the test explicitly skips and database acceptance remains open.
- No real database was provisioned, no migration applied to Hestia, and no public commerce route was enabled. The Laravel migration, repository services, cross-row invariants, concurrency, refund and fulfillment authorization remain open.
- Next: check schema CI evidence (distinguish skip from pass), confirm supported Hestia/Laravel versions, build transaction services and mock/real DB tests. Do not modify shared runner packages or Hestia without approval.

## Checkpoint following 50713c8
- Verified mandatory database integration run 47666524095 on dcc-ci-dcc-tmsite-03, PHP 8.3.36 and MariaDB 11.8.9, explicit schema pass from job logs, zero artifacts.
- Authored transactional sandbox order/reservation repository, random hashed guest credential, safe cancellation before payment intent, rollback and two-process stock contention tests. CI pending. No public checkout or actual gateway calls.
- Next: verify repository CI, then payment intent persistence and reconciliation; Laravel/Hestia compatibility, expiry worker, idempotent order creation, shipping/tax and fulfillment remain open. No host changes or deployment.

## Catalog administration requirement
- Owner requested easy product addition and removal from backend. Added manage-product-catalog OpenSpec proposal, design, requirements and tasks; catalog UI and persistence are not implemented yet. Prioritize browser-based product workflow alongside secure commerce services; no live publication or deployment.

## Order fulfillment requirement
- Added manage-order-fulfillment OpenSpec proposal, design, requirements and tasks for admin/employee order queue, production lifecycle, carrier/tracking, completion and durable staff/customer notifications. This is specification only; no real orders, email or shipment actions implemented or authorized. Integrate with verified payments, inventory and protected catalog administration.

## Upgrade and recovery requirement
- Added manage-upgrades-backups-recovery OpenSpec proposal, design, requirements and tasks for nondestructive versioned upgrades, encrypted portable consistent backups, fresh-host recovery, persistent side-effect gate, historical event/delivery preservation, restored queue quarantine and explicit single-instance cutover. The owner specifically requires no replay of historical order confirmations after migration. This is specification only; no updater, backup/restore, worker or notification gate is implemented yet. Establish recovery gate before connecting external effects; verify zero historical outbound calls in isolated tests.

## Checkpoint following f813e7c
- Verified run 47671830264 on dcc-ci-dcc-tmsite-03, zero artifacts; storefront/payment/quote tests, MariaDB schema and repository tests (including concurrent stock reservation), all five OpenSpec validations and Unslop detector passed.
- Authored installation-local fail-closed dispatch gate, independent private state, generation rotation on recovery, explicit activation then channel enablement, and fake callback tests including 250 stale-generation attempts after activation. CI pending.
- No external transport, installer, restore, event ledger or privileged UI connected. Cross-process fencing verification, source-host fencing, power-loss durability and full restore acceptance remain open. No live effects or deployment.

## Checkpoint following 13e69bd
- Verified run 47674035606 on dcc-ci-dcc-tmsite-02, zero artifacts; recovery gate, storefront, domain, MariaDB and all five OpenSpec/Unslop checks passed.
- Authored additive sandbox notification ledger schema, stable per-order event identity, immutable generation-scoped intent keys, transaction-coupled recording, committed claim before fake send, ambiguous hold and restore quarantine. Added isolated MariaDB tests covering rollback, duplicate event replay, sent history, quarantine and genuinely new notifications. CI pending.
- No real mail transport, privileged restore/activation, trusted transition integration, recipient addresses or public routes. Historical data import must never call record; source fencing, full backup restore and concurrent dispatch tests remain open. No deployment or live effects.

## Checkpoint following c2cee0a
- Verified run 47677196605 on dcc-ci-dcc-tmsite-03, zero artifacts; notification ledger integration (deduplication, rollback, ambiguity and quarantine), recovery, order contention, payment domain and all OpenSpec/Unslop checks passed.
- Authored sandbox payment repository and additive generation binding: authenticated guest intent creation, stable operation keys, provider identity binding, verified capture persistence, ambiguity hold, stale generation rejection and isolated MariaDB tests. CI pending.
- Capture evidence does not release fulfillment or create mail. No PayPal transport, live credentials, payment network calls, provider operation claims or public routes. Next verify CI and integrate trusted orchestration/eligibility, inventory and notification transitions; confirm Laravel/Hestia compatibility. No deployment.

## Checkpoint following 2f0ac3c
- Verified run 47677538307 on dcc-ci-dcc-tmsite-01, zero artifacts; payment repository integration, prior domain and database tests, all OpenSpec and Unslop checks passed.
- Authored synthetic-only fresh-capture settlement seam and schema 004: atomic stock consumption, paid/queued status, generation-bound fulfillment intent and notification ledger entries; tests for duplicate capture, expired/ambiguous/ineligible holds, transaction rollback and stale generation. CI pending.
- Real eligibility checks and trusted orchestration are not implemented; no public route, real provider call, email or fulfillment dispatch. Full reconciliation, actual shipping/refund/dispute checks, Laravel/Hestia compatibility and recovery remain open. Next verify CI and advance payment orchestration or catalog persistence; no deployment.

## Checkpoint following 2010ef6
- Verified run 47684307805 on dcc-ci-dcc-tmsite-03, zero artifacts; synthetic settlement, prior domain/database tests, all OpenSpec and Unslop checks passed.
- Authored additive catalog schema 005 and sandbox lifecycle repository for drafts, edit, duplicate, publish, hide, archive, restore, stock adjustment, active quote snapshots and audit history; isolated integration tests pending CI.
- No admin/public routes or actual product publication. Catalog-aware reservation locks, trusted admin MFA/authorization, media, safe draft deletion and actual storefront integration remain open. Next verify CI and integrate locked catalog quoting/reservation, then administrative framework. No deployment.

## Checkpoint following 194069c
- Verified run 47687224732 on dcc-ci-dcc-tmsite-02, zero artifacts, explicit catalog integration pass and all earlier test/OpenSpec/Unslop checks passed.
- Authored versioned catalog quotes, transaction-locked active product/price/name/version revalidation, guarded legacy synthetic reservation seam and tests for stale prices, hidden/re-published products, forged/unversioned quotes, insufficient stock and mixed-cart rejection. CI pending.
- Conservative policy: any product version change requires renewed review. Historical line snapshots unchanged. No browser checkout or admin routes, real rates, deployment or external actions. Cross-process catalog publication race testing and framework integration remain open.

## Checkpoint following 5c1ff08
- Verified run 47688016521 on dcc-ci-dcc-tmsite-02, zero artifacts; stale catalog quote rejection and all prior integration/OpenSpec/Unslop tests passed. PHP 8.3.36 confirmed.
- Selected Laravel 13 candidate from official PHP/support requirements; authored root Composer manifest, isolated disabled-by-default framework bootstrap, HTTP/CLI entry points, conservative preview config and CI static/platform preflight. No dependencies resolved or installed; no lockfile or real boot yet. CI pending.
- Existing public preview untouched; no actual admin authentication, MFA, data integration, new public route, deployment or external actions. Next verify preflight, resolve and review a locked dependency set with no scripts/plugins and run real isolated boot tests before adding protected admin functionality. Actual Hestia stack remains unverified.

## Checkpoint following 9a72a51
- Verified CI 48296237993 on dedicated dcc-ci-dcc-tmsite-04, zero artifacts. PHP 8.3.36 all declared extensions present, Composer available, candidate Laravel 13.46.0 audited and booted via CLI, HTTP kernel and front controller; prior integration gates passed. Previous failure 48296089058 superseded by successful run.
- Recovered exact candidate Composer lock from explicit source metadata log markers, checked platform constraints, package types and HTTPS source/dist references; committed lock and removed automatic resolution/log dumping from CI. Locked install/audit/platform/boot verification pending. No vendor or cache upload.
- Next: verify committed lock checksum against candidate and CI, then authenticated admin foundation. Actual Hestia compatibility, protected routes and deployment remain open. No external effects.
