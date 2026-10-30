# Upgrading

## Unreleased: FW-006 webhook robustness

- Handle the new `PaymentStatus::Refunded` enum case in custom exhaustive matches and
  integrations. Existing string status columns already support its value; no schema
  migration is required.
- `PaymentStatus::canTransitionTo()` protects completed and refunded payments. Custom
  providers should return `Refunded` only for an explicit full refund; partial refunds
  remain `Completed`. Provider lookup errors must throw instead of returning `Failed`.
- Webhooks now return an empty HTTP 200 body for both known and unknown transaction
  references. Update clients that expected `OK` or an HTTP 404 for an unknown reference.
  A mismatched provider still returns HTTP 404, and processing errors return HTTP 500.

## Unreleased: FW-005 payment return status

- Generate a Doctrine migration in the host application for four nullable wizard-form
  properties: `paymentPendingTitle` and `paymentFailedTitle` (string, length 255),
  `paymentPendingText` and `paymentFailedText` (text). Column names follow the host's
  Doctrine naming strategy. The bundle does not ship migration classes.
- Custom `WizardFormInterface` implementations must implement getters and setters for
  these four properties.
- Update custom `ReturnUrlServiceInterface` implementations: the second argument of
  `buildSignedFinalUrl()` is now `string $submissionUuid`, replacing `$status`.
  Sign `fw_submission` rather than `fw_status` and pass the submission UUID from custom
  payment providers. The default Mollie provider already does this.
- Status-only payment return URLs issued before this upgrade are ignored. They cannot
  display a success screen. Webhooks continue to update their submissions.
