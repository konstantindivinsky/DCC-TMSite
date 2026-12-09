## ADDED Requirements
### Requirement: Browse the approved storefront
The storefront SHALL provide responsive navigation, a product-focused hero, an off-white catalog, scent details, discovery kit and support information.
#### Scenario: Browse a fragrance
- **WHEN** a visitor selects a fragrance
- **THEN** its detail page shows the preview price, size and scent description with an add-to-bag form.

### Requirement: Maintain a safe session cart
The storefront SHALL validate CSRF and product identifiers, bound quantities and calculate totals in integer cents on the server.
#### Scenario: Add a product
- **WHEN** a visitor submits a valid add-to-bag form
- **THEN** the session cart quantity increases and the cart displays the recalculated subtotal.
#### Scenario: Invalid request
- **WHEN** a mutation lacks a valid CSRF token or product
- **THEN** it is rejected without changing the cart.

### Requirement: Prevent live transactions
The preview SHALL clearly disclose illustrative data and SHALL NOT collect payment details, personal information, or submit real orders.
#### Scenario: Checkout preview
- **WHEN** a visitor opens checkout
- **THEN** the order summary and disabled purchase capability are explained without requesting personal information.
