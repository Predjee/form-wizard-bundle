# Upgrading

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
