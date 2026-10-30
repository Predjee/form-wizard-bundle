# Payment Lifecycle

Payments are optional in the wizard system and only occur when the calculated price of a submission is greater than zero.

---

## Overview

```mermaid
flowchart TD
    A[Submission] --> B[Price calculation]
    B --> C{Price > 0?}
    C -->|Yes| D[Select payment provider]
    C -->|No| G[Completion]
    D --> E[PSP redirect]
    E --> F[Webhook / redirect return]
    F --> H[Payment confirmation]
    H -->|Success| G[Completion]
    H -->|Failed| I[WizardPaymentFailedEvent]
```

---

## Step 1 — Submission

The user completes wizard steps.

During submission the system calculates a **total price** based on the configured wizard fields.

Prices can be defined at multiple levels:

| Level | Description |
|-------|-------------|
| Form level | A fixed price applied to the entire submission |
| Field level | A price attached to a specific field value |
| Nested field structures | Prices within repeatable groups or conditional fields |

---

## Step 2 — Payment Initiation

If the calculated price is greater than zero:

1. A payment provider is selected
2. A transaction is created
3. The user is redirected to the PSP

**Example providers:**
- Mollie
- Stripe
- Custom implementations via `#[AsPaymentProvider]`

---

## Step 3 — PSP Interaction

The user completes the payment on the provider platform.

The bundle supports the following response mechanisms:

| Mechanism | Description |
|-----------|-------------|
| Redirect return | User is sent back to the wizard after payment |
| Webhook | PSP sends a server-side notification |
| Both | Most providers use a combination of both |

Redirect return locations are restricted to root-relative paths and absolute `http(s)` URLs on the current host. External or unsafe `return_to` values are ignored.

---

## Step 4 — Payment Confirmation

The system verifies the payment using the configured provider.

```
Provider::fetchStatus(transactionId) → PaymentStatus
```

The provider returns a `PaymentStatus` which determines the next step in the lifecycle.

---

## Step 5 — Completion

After a successful payment:

- The submission is marked **completed**
- Completion events are dispatched
- Notifications may be sent
- Exports become available

---

## Idempotency

Payment processing must be **idempotent**.

> Multiple retries — whether from webhooks or redirects — must never cause duplicate side effects.

```mermaid
sequenceDiagram
    PSP->>Bundle: Webhook (attempt 1)
    Bundle->>Bundle: Process payment
    Bundle-->>PSP: 200 OK
    PSP->>Bundle: Webhook (attempt 2)
    Bundle->>Bundle: Already processed, skip
    Bundle-->>PSP: 200 OK
    PSP->>Bundle: Webhook (attempt 3)
    Bundle->>Bundle: Already processed, skip
    Bundle-->>PSP: 200 OK
```

This means the system guarantees:

| Scenario | Guarantee |
|----------|-----------|
| Duplicate webhook calls | Only processed once |
| User returning via redirect multiple times | No duplicate submissions |
| Retry after failure | No duplicate notifications |

## Payment return screens

Return URLs sign `fw_submission` and `fw_wizard_id`; URL parameters never declare payment
success. `WizardReturnListener` validates the signature and wizard/submission association,
then calls `PaymentStatusProcessor::processBySubmissionUuid()`. The runtime renders success
for completed payments, a processing screen for open/pending payments, or a failure screen
for cancelled/failed/expired payments. Provider status lookup errors show processing.

A session-bound retry token protects the failure screen's POST action. The action checks
the latest provider status and starts another payment for the same submission only when
the previous payment is cancelled, failed or expired. Both initial payment initiation
errors and retry errors display the failure screen. Retries do not recreate the submission
or dispatch another submission-created event.

Processing/failure titles and plain-text messages are configurable per wizard, with EN/NL
translation defaults. Successful returns keep using the wizard's success settings.

## Webhook status guarantees

`PaymentStatus::canTransitionTo()` defines the permitted updates:

| Stored status | Accepted provider statuses |
| --- | --- |
| Completed | Completed, Refunded |
| Refunded | Refunded |
| Open, Pending, Cancelled, Failed, Expired | Any status |

Rejected updates leave the stored status unchanged. Repeated completion notifications do
not dispatch another completion event or processing message. The provider's paid flag is
not sufficient to clear a refund: Mollie refund amounts are checked before the paid flag,
using integer cents. Only a full refund changes the status to `Refunded`; partial refunds
leave it completed. Refunded returns show a refund message and cannot start a retry.

Webhook provider aliases must match the submission's provider before any provider API call.
A mismatch returns an empty HTTP 404. Known and unknown transaction references both receive
an empty HTTP 200, and unknown references are logged at notice level. Provider exceptions
return HTTP 500 without updating the submission, allowing Mollie to retry the notification.
