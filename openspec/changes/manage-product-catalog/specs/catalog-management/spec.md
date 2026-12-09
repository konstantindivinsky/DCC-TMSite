## ADDED Requirements

### Requirement: Simple browser-based product management
The system SHALL provide an authenticated and authorized administration interface for listing, searching, creating, editing, duplicating and managing product visibility without source code or database edits.

#### Scenario: Add a fragrance
- **WHEN** an authorized administrator enters valid product information and saves
- **THEN** the system creates a draft and permits preview and explicit publication after validation.

#### Scenario: Duplicate a product
- **WHEN** an authorized administrator duplicates an existing product
- **THEN** the system creates a draft with a new unique SKU and slug before publication, without copying inventory or reservations.

### Requirement: Automatic storefront synchronization
The system SHALL present published catalog records using the approved storefront design and SHALL use current trusted catalog data when creating a new order.

#### Scenario: Publish or update a product
- **WHEN** an authorized administrator publishes a valid product or saves changes to an active product
- **THEN** the storefront displays the updated eligible catalog without a code deployment and preserves previously placed order snapshots.

#### Scenario: Hide or archive a product
- **WHEN** an authorized administrator hides or archives a product
- **THEN** the product disappears from public browsing and search and cannot be newly reserved or purchased; historical orders and existing payment reconciliation remain intact.

#### Scenario: Product in a stale cart
- **WHEN** a customer attempts checkout with a product that has become unavailable
- **THEN** the system explains the change and blocks new order creation until the cart is valid.

### Requirement: Safe product removal and restoration
The system SHALL preserve historical SKU identity, order lines, payment records, and outstanding reservation consistency when managing product lifecycle.

#### Scenario: Remove a previously sold product
- **WHEN** an administrator requests permanent deletion of a product with dependent records or a historical order
- **THEN** the system refuses deletion and offers archiving instead.

#### Scenario: Restore an archived product
- **WHEN** an authorized administrator restores an archived product
- **THEN** the product returns to draft for explicit review and publication.

### Requirement: Protected catalog administration
The system SHALL enforce role authorization, MFA-protected administration, CSRF protection, validated inputs, secure image handling and auditable changes, including inventory adjustments.

#### Scenario: Invalid or unauthorized change
- **WHEN** an unauthorized request or invalid upload or catalog mutation is submitted
- **THEN** the system rejects it without changing product data, stock, or public visibility.
