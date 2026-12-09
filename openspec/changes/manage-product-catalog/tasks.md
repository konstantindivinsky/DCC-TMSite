## 1. Requirements and persistence
- [x] Record owner requirement for easy browser-based product addition and removal.
- [x] Author additive sandbox catalog and audit schema, lifecycle/stock repository and isolated integration tests (CI pending).
- [x] Verify initial schema/repository integration tests (run 47687224732).
- [ ] Complete media/reference policy and versioned migration integration.
- [x] Author version-aware catalog quote/reservation seam, lock-based validation and negative integration tests (CI pending).
- [x] Verify stale cart integration tests (run 47688016521).
- [ ] Verify cross-process publication/reservation contention and wire trusted server quote review to storefront.
## 2. Admin and storefront
- [ ] Implement MFA/role-protected product list, search, filters and simple add/edit/duplicate forms.
- [ ] Implement preview, publish, hide, archive, restore and guarded draft deletion.
- [ ] Implement validated image uploads, alt text, collections and ordering.
- [ ] Implement transactional stock adjustments, concurrency safeguards and audit log.
- [ ] Replace hard-coded preview catalog with persistent active records and stale-cart messaging.
## 3. Acceptance
- [ ] Run local-only CI tests for lifecycle, permissions, upload rejection, references, concurrency and historical order integrity.
- [ ] Review actual admin and storefront on desktop/mobile against approved design and Unslop Anything.
- [ ] Demonstrate adding, publishing, editing, hiding and restoring a fragrance without touching code.
- [ ] Obtain owner acceptance before production publication or live sales.
