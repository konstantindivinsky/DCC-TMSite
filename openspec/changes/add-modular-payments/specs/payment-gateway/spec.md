## ADDED Requirements

### Requirement: Modular hosted payment gateway
The application SHALL support PayPal as the initial hosted approval provider through a provider-neutral adapter and SHALL NOT collect or store card numbers or security codes.

#### Scenario: PayPal sandbox checkout
- **WHEN** an eligible cart is submitted in sandbox mode
- **THEN** the server creates a PayPal Orders v2 order from validated server totals and redirects the customer to provider-hosted approval.

#### Scenario: Future provider switch
- **WHEN** an administrator changes the enabled default provider
- **THEN** new orders use that provider while existing payments, refunds and reconciliation remain bound to their original provider.

### Requirement: Verified payment and idempotency
The system SHALL release an order for fulfillment only after authoritative server-side verification of successful capture for the expected merchant, currency, amount and order. It SHALL verify webhook authenticity and handle retries idempotently.

#### Scenario: Unverified return
- **WHEN** a browser returns from hosted approval without verified successful capture
- **THEN** the order remains unpaid or pending reconciliation and fulfillment is blocked.

#### Scenario: Duplicate capture or webhook
- **WHEN** a capture request or authenticated payment event is repeated
- **THEN** the system reconciles the existing payment without duplicate capture, inventory deduction or fulfillment.

#### Scenario: Invalid amount or signature
- **WHEN** a notification is invalid or the provider response differs from the immutable order totals or expected merchant
- **THEN** the system rejects or quarantines the event and does not fulfill the order.

### Requirement: Secure payment configuration
The system SHALL default to sandbox or disabled payment mode, keep credentials outside source control and public web root, redact secrets from logs, and require authenticated authorized MFA-protected administration and explicit owner approval before enabling live payments.

#### Scenario: Missing or unapproved live configuration
- **WHEN** live checkout is requested without approved configuration and passed acceptance gates
- **THEN** the system refuses live payment creation.

### Requirement: Order consistency and recovery
The system SHALL persist order and provider identifiers, enforce server-side eligibility and inventory checks, and support safe reconciliation of ambiguous or expired payment sessions.

#### Scenario: Interrupted capture
- **WHEN** a provider capture request times out
- **THEN** the system queries authoritative provider state before retrying and keeps fulfillment blocked until payment is verified.
