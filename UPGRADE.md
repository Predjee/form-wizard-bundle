# Upgrading


## Unreleased: framework-agnostic templates (FW-403–405)

- Templates render `yw-*` hook classes plus `yiggle_form_wizard.theme.classes`. If you copied templates only to change classes, delete the overrides and configure the classes instead (see `docs/extension-points.md`).
- The step title is an `h2` by default; set `theme.heading_level: 1` for the old `h1`.
- `_receipt_mobile_body.html.twig` and `_content.html.twig` were removed. Overrides that include `_receipt_mobile_body` keep working only if you also override that file.
- Every field now renders an empty `.yw-errors#{id}_errors` container; CSS that styles `.yw-errors` should hide it when empty (`.yw-errors:empty { display: none }`).
- Mail colors moved to `yiggle_form_wizard.mail.theme`; set it to keep your own palette.

## Unreleased: FW-102 server-side condition enforcement

- Configured conditions now affect validation, stored submissions, pricing, mail and exports.
  Hidden fields do not validate, their answers are removed at completion, and they contribute
  no field or base prices. The wizard-level fixed amount remains unconditional.
- Hidden customer-email fields are not eligible recipient addresses. CSV columns remain
  present with empty hidden cells. Exports and notifications of historical submissions apply
  the current wizard rules, without rewriting historical data.
- Receipt previews replace the submitted step's answers, so omitted checkboxes no longer
  retain saved checked values. Unvisited steps remain available during flow navigation.
- No additional schema migration is required beyond FW-101's nullable condition columns.
  Forms without conditions keep their existing behavior. Browser updates and navigation
  step skipping are separate tickets.

## Unreleased: FW-101 condition evaluation foundation

- Generate a host Doctrine migration adding nullable JSON `conditions` columns to
  `fw_steps` and `fw_step_fields`. Keep existing rows null for unconditional visibility.
  The bundle does not ship migrations.
- Custom `WizardStepInterface` and `WizardStepFieldInterface` implementations must add
  `getConditions(): ?ConditionSet` and `setConditions(?ConditionSet): self`, using
  `Domain\Model\Condition\ConditionSet`. The built-in entities handle JSON conversion.
- Direct `WizardFieldTypeHandlerInterface` implementations must provide
  `getSupportedConditionOperators(): array` returning a list of `ConditionOperator` cases.
  Implementations extending `AbstractWizardFieldTypeHandler` inherit text-oriented defaults.
- Use `Domain\Contract\ConditionEvaluatorInterface` for custom condition consumers.
  References use step UUIDs and field names, and missing/hidden/later sources fail closed.
  FW-101 does not yet enable condition enforcement in public forms, pricing or notifications.

## Unreleased: FW-007 remaining hardening

- Generate a host Doctrine migration adding the non-null boolean `published` property to
  the wizard-form table with a database default of true. Backfill existing rows as true.
  The bundle ships no migrations. The **Published** admin setting now gates public forms,
  submissions and receipt previews, including runtime use by embedded forms.
- Custom `WizardFormInterface` implementations must add `isPublished(): bool` and
  `setPublished(bool): self`, with existing forms remaining published after upgrade.
- Payment return URLs now expire 24 hours after signing. Previously issued signatures
  without expiration are ignored. Provider webhooks continue to synchronize payment status.
  Custom signers must include Symfony UriSigner's `_expiration` parameter in the signature.
- Run Composer to install the new direct `symfony/html-sanitizer` and `twig/intl-extra`
  dependencies. The latter supplies the currency filter already used by receipt templates.
- Editor HTML is sanitized at rendering. Unsafe markup and attributes, including scripts,
  embedded content and event handlers, no longer render. Custom templates should use
  `sanitize_html('yiggle_form_wizard.admin_html')` rather than applying `raw` to stored HTML.
  Review the host's trusted hosts, rate limits and editor permissions as described in README.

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
