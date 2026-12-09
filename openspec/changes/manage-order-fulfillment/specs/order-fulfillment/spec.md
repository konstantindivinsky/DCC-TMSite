## ADDED Requirements

### Requirement: Staff order queue and access
The system SHALL provide an MFA-protected administrative order queue and order detail interface accessible to authorized administrators and fulfillment employees, with search, status filters, order contents, necessary shipping details and independent payment and fulfillment indicators.

#### Scenario: Employee reviews orders
- **WHEN** an authorized employee opens the order queue
- **THEN** the system shows orders permitted by their role, including new and blocked orders, without exposing gateway credentials or unrelated administration controls.

#### Scenario: Unauthorized order operation
- **WHEN** an unauthorized user requests an order record or mutation
- **THEN** the system denies access without disclosing customer data or changing state.

### Requirement: New paid order notification
The system SHALL create a new operational order and a durable staff notification intent only after authoritative payment verification and eligibility checks, without duplicate queue entries or notification intents.

#### Scenario: Verified payment
- **WHEN** an eligible successful payment is verified
- **THEN** the order appears as New and a notification is queued for configured staff recipients.

#### Scenario: Repeated payment event
- **WHEN** the same verified payment is processed again
- **THEN** the system does not create another new order or duplicate notification intent.

### Requirement: Auditable production workflow
The system SHALL support the operational progression New, Accepted, In production, Packaging, Ready to ship and Shipped / Completed, plus guarded hold and cancellation actions, separate from payment state.

#### Scenario: Accept and progress
- **WHEN** an authorized employee performs a valid next-stage action on an eligible order
- **THEN** the operational stage advances and the actor and timestamp are recorded without altering verified payment status.

#### Scenario: Blocked or stale transition
- **WHEN** a transition is invalid, stale, unauthorized or conflicts with a payment, refund, dispute or inventory hold
- **THEN** the system refuses it and displays an actionable explanation without corrupting history.

### Requirement: Confirm shipment and complete order
The system SHALL allow an authorized employee to enter carrier and tracking information, confirm actual carrier handoff, and mark an eligible order operationally completed with a durable customer shipment notification intent.

#### Scenario: Ship an order
- **WHEN** an authorized employee confirms shipment of a fully eligible ready-to-ship order with valid carrier and tracking number
- **THEN** the system records the shipment, sets the operational state to completed, records the employee and timestamp, and queues the customer email containing tracking information.

#### Scenario: Duplicate or incomplete shipment action
- **WHEN** the action is repeated or lacks required tracking details or eligibility
- **THEN** the system prevents duplicate shipment and notification intents or rejects the incomplete action.

### Requirement: Reliable and private transactional notifications
The system SHALL deliver staff and customer emails through a durable notification queue with retry, auditable failure handling, recipient protection and test-mode isolation.

#### Scenario: Mail transport failure
- **WHEN** delivery fails or is ambiguous after a recorded order or shipment
- **THEN** the operational transaction remains recorded, the notification status is visible, and safe retry or authorized reconciliation is available.

#### Scenario: Sandbox testing
- **WHEN** a sandbox order or shipment is processed
- **THEN** the system uses a fake transport or isolated mail sink and sends no real customer or staff email.

### Requirement: Customer tracking access
The system SHALL expose customer-visible shipment information only to the authorized customer or holder of a scoped high-entropy guest credential, without exposing internal notes or other orders.

#### Scenario: Customer views completed order
- **WHEN** an authorized customer opens the order details
- **THEN** the customer sees shipment status, carrier, tracking number and supported carrier link without a false delivery claim.
