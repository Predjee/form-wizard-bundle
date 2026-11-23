# Changelog

All notable changes to this project will be documented in this file.

---

## [Unreleased]

### Added
- FW-501 (part) Submissions tab on a form: paginated list with reference, date, customer email, total, payment status and confirmation status, searchable by reference or answer. **Send confirmation again** (new `EDIT` permission on `yiggle.dynamic_form_wizard_submissions`) sends a queued or failed confirmation right away, or the customer mail again. New contract `Application\Contract\CustomerMailerInterface`, implemented by `EmailNotifier`. Rebuild the Sulu admin after updating.
- FW-505 Processing dashboard for technical roles, behind the new Sulu permission `yiggle.dynamic_form_wizard_processing` (`VIEW`, `EDIT` to retry and `DELETE` to remove failed messages). **Overview** with status per signal (queue, consumer heartbeat, failed messages, missing confirmations, open payments) and throughput over 24 hours and 7 days; **Failed messages** with error and retry count; **Missing confirmation** with Send confirmation again. New option `yiggle_form_wizard.processing` (`queue_transport`, `failure_transport`). Replaces the unreleased FW-504 form reports and their permission `yiggle.dynamic_form_wizard_reports`. No migration needed; rebuild the Sulu admin.
- Menu: **Forms** and **Processing** are sub items of one **Yiggle Form Wizard** item, so only the active one is highlighted, also while adding or editing a form.

## [0.5.0] - 2026-11-20

### Changed
- Mail texts: repeatable groups (e.g. participants) get a **repeat block** `{{#participants}} … {{/participants}}` that is rendered once per row, with `{{nr}}` and the row fields inside it, plus `{{participants}}` (one line per row instead of one comma-separated string), `{{participants.count}}` and `{{participants.<field>}}` (that field of all rows). "Insert data" offers them per group; subjects only get the one-line variants. Answers stay HTML-escaped. Rebuild the Sulu admin after updating.
- FW-403/404/405 framework-agnostic templates: every element renders a stable `yw-*` hook class plus the classes configured under `yiggle_form_wizard.theme.classes` (`yw_class()`), so a host styles the wizard with Tailwind, Bootstrap or its own CSS through config instead of copying templates. New options `theme.heading_level` (step title `h2` by default, was `h1`) and `theme.page_template` (payment retry page inside the site layout). No inline styles anymore: field widths are `yw-col-N` classes, progress is one segment per step, the mobile receipt is a `<details>` element, and one `_receipt` partial serves sidebar, mobile and streams. The markup contract is documented in `docs/extension-points.md`.
- Mail: all colors, the font and radii come from design tokens under `yiggle_form_wizard.mail.theme`; the template has no hardcoded colors.
- Live validation: every field always has an (empty) `#{id}_errors` container; the JavaScript empties it instead of removing it and listens to all inputs inside `.yw-field`, regardless of their classes. Validation streams use `update`.
- BC: removed `components/wizard/_receipt_mobile_body.html.twig` and the unused `_content.html.twig`; the default variant is `card` (the non-existent `minimal` default is gone). Overrides of the old templates keep working, but compare them with the new blocks; streams now `update` the receipt containers instead of replacing them.
- FW-402: the bundle ships UX package metadata (`assets/package.json`) and maps its Stimulus controllers for AssetMapper itself (`yiggle/form-wizard-bundle/controllers`). A host only adds `"@yiggle/form-wizard-bundle"` to `assets/controllers.json` (see README); manual `asset_mapper.yaml` paths, importmap entries and `app.register()` calls can be removed. Existing manual setups keep working.
- Rules and export filters: new operator **contains** (case-insensitive) for text, multi-line text, e-mail and phone fields, server-side and live in the browser. Rebuild the Sulu admin after updating.
- Date field: optional **minimum and maximum age** in years (for a date of birth), counted on the day the form is filled in.
- New field type **Consent (privacy/terms)**: never pre-ticked, optional link to the privacy statement or terms; the moment of consent is the submission date.
- FW-502 (part 2): `yiggle:form-wizard:personal-data <email> [--export=file.json] [--delete]` finds every submission over all forms that contains an e-mail address, for access and erasure requests.
- Security: the payment retry page only accepts a POST from its own site (Origin/Referer check), because its template has no form token.
- FW-502 (part 1): `yiggle:form-wizard:purge-submissions --older-than=<months> [--form=<uuid>] [--anonymize-paid] [--dry-run]` deletes submissions and their uploads older than the retention period; with `--anonymize-paid` paid and refunded submissions keep amount, status, date and reference but lose their answers and files. Default period via `yiggle_form_wizard.retention.months` (unset = nothing is deleted without `--older-than`). Run it daily.
- BC (FW-502): `WizardFileStorageInterface` gained `deleteSubmissionFiles()`.
- FW-304: new **Quantity (with price)** field: unit price, minimum, maximum (default 100), step and default quantity. The price is quantity × unit price in cents and always comes from the configuration; the receipt shows "3 × € 15,00". Works inside repeatable groups and in rules (is, greater than, less than…). Rebuild the Sulu admin after updating.
- Security: text, e-mail, phone and multi-line text fields now have a server-side maximum length (255, 254, 40 and 5000 characters), so unbounded input can no longer fill the session or the database.
- Admin: saving a form is refused (HTTP 422 with a clear message) when a field or repeatable row field has an unusable name (key) or the same name as another field in the same step or row. Such names used to break the public form or let one answer overwrite another.
- Security (FW-503, part 1): public wizards get spam protection without a captcha or extra package: a hidden honeypot field, a minimum of 3 seconds between opening and finishing, and at most 20 finished wizards per IP address per hour (application cache). Blocked submissions see the normal success page but are logged and neither stored nor mailed; over the limit the step shows an error with HTTP 429. Configure under `yiggle_form_wizard.spam_protection` (`honeypot`, `min_seconds`, `max_completions`, `interval`; 0 disables a check). Templates that render `form_rest(form)` need no change.
- Security: a file upload field no longer stores more files than it allows; extra files in one request are refused before they reach the temporary storage.
- Export: the export button opens a dialog with file type (Excel or CSV), payment statuses, period, total range and answer filters per form field, including fields inside a repeatable group (only matching rows are kept). The new Excel export is written by the bundle (needs only ext-zip) and has filter buttons, a frozen header and real dates and amounts. Both formats gained a *Payment status* column for forms with payments. Rebuild the Sulu admin after updating.
- Admin: the hidden step id field no longer leaves a large gap above "Fields". "Only show if…" is disabled, with an explanation, until there is an earlier field to refer to. The rule builder puts the field picker on its own row and wraps operator and value in narrow (nested) blocks. Checkboxes show their label next to the box so labels no longer overlap, and the option value field has a translated label. Rebuild the Sulu admin after updating.
- Fixed: finishing a wizard through steps that are skipped by their visibility rule now keeps the answers of the last submitted step, so its prices count and the payment is no longer skipped.
- FW-302: new **Text / image** field type with the Sulu text editor, an optional media-library image and an optional heading. It has no input and stores nothing; it supports visibility rules and is sanitized. Display-only field types implement the new `DisplayOnlyFieldTypeInterface`, which also hides the required and mail checkboxes in the admin; the rule builder only offers fields that support at least one operator.
- BC (FW-302): `MailLogoUrlResolverInterface` now extends the new `MediaUrlResolverInterface`. Rebuild the Sulu admin after updating.
- FW-301: new **File upload** field. Editors choose the allowed kinds (images, PDF, Word/Excel), the size and number of files, and attachment or download link for the mail to us. Uploads are checked on their content, stored outside the webroot through Flysystem (`yiggle_form_wizard.uploads`), kept between steps and moved to the submission on completion. Admins with access to submissions can download them; the CSV export shows the file name and the admin link. `yiggle:form-wizard:purge-uploads` deletes uploads of unfinished forms. The receipt preview no longer sends files along.
- BC (FW-301): requires `league/flysystem` and `league/flysystem-local` (already installed with Sulu). `EmailNotifier`, `SubmissionCsvExporter` and `WizardSubmissionCreator` gained optional constructor arguments. No schema change.
- FW-206: mail branding via `yiggle_form_wizard.mail.brand_color`, `logo_url` and `footer_text`, overridable per form (color, media-library logo, footer) on the email tab. Developers can register extra templates under `mail.templates`; editors choose them by name. Every mail now has a plain-text part (`emails/wizard_mail.txt.twig`). A "Send test mail to me" toolbar button sends both mails with example answers to the logged-in admin. The hardcoded green bar and the "Yiggle" footer fallback are gone; the default color is `#0f172a`.
- Schema (FW-206): add a nullable JSON `mailBranding` column to `fw_forms`. Generate the migration in the host application; the bundle ships no migrations.
- BC (FW-206): custom `WizardFormInterface` implementations must add `getMailBranding()` and `setMailBranding()`. Overridden mail templates should use `branding.brandColor` and `senderName`; set `mail.brand_color: '#a3c644'` to keep the old color. Rebuild the Sulu admin after updating.
- Fixed (FW-206): project templates under `templates/bundles/YiggleFormWizardBundle/` now override the bundle templates. The bundle no longer prepends its own Twig path, which used to take precedence over the override folder.
- FW-205: optional customer mails when a payment fails or is cancelled and when a payment is still open after a set number of hours, each with its own subject and text and a "Pay now" button that leads to a signed page to pay again. Every mail type, including the confirmation, is sent at most once per submission. Status mails go through the new `SendStatusMail` message; route it to an async transport (the reminder uses a delay).
- Schema (FW-205): add a nullable JSON `statusMails` column to `fw_forms` and a new `fw_sent_notifications` table (unique per submission and type, cascades on submission delete). Generate the migration in the host application; the bundle ships no migrations. On MySQL the new table must use the same collation as `fw_submission`, otherwise the foreign key is rejected (error 3780); set `doctrine.dbal.default_table_options.collation` to match, or convert the table with `ALTER TABLE fw_sent_notifications CONVERT TO CHARACTER SET utf8mb4 COLLATE <collation of fw_submission>`.
- BC (FW-205): custom `WizardFormInterface` implementations must add `getStatusMail()` and `setStatusMail()`. `ProcessSubmissionHandler` and `WizardPaymentInitiator` gained constructor arguments; a confirmation that was already sent for a submission is no longer sent again when `ProcessSubmission` is dispatched twice.
- FW-204: receivers of the mail to us can have a rule (*Only send if…*), and the mail to the customer can have extra text blocks below the main text, each shown only when its rule is met. Rules use the existing rule builder and may refer to any field; they are validated on save (HTTP 422) and evaluated server-side on the visible answers.
- Schema (FW-204): add a nullable JSON `customerTextBlocks` wizard-form column. Receiver rules are stored inside the existing `receivers` JSON. Generate the migration in the host application; the bundle ships no migrations.
- BC (FW-204): custom `WizardFormInterface` implementations must add `getCustomerTextBlocks()` and `setCustomerTextBlocks()`. Rebuild the Sulu admin after updating.
- FW-202: the mail settings are split into "Sender", "Mail to us" and "Mail to the customer", each with its own subject, text, on/off and "Show submitted data" switch. The customer subject falls back to the shared subject, so existing wizards keep their subject for both mails. The mail to us gets `Reply-To` set to the customer's email address when known.
- Schema (FW-202): add a nullable `customerSubject` string column and a non-null boolean `includeFormCopyInAdminMail` column with default `true` (existing admin mails keep showing the data). Generate the migration in the host application; the bundle ships no migrations.
- BC (FW-202): custom `WizardFormInterface` implementations must add the matching getters and setters.
- FW-201: mail subjects and texts support variables: `{{field_name}}` for any visible answer and `{{reference}}`, `{{date}}`, `{{total}}`, `{{payment_status}}`, `{{form}}` (Dutch aliases `referentie`, `datum`, `totaal`, `betaalstatus`, `formulier`), with an optional fallback `{{name|friend}}`. Editors insert them with an "Insert data" button at the cursor. Values are HTML-escaped; admin text is never evaluated as a template.
- FW-203: emails can show the cost overview (lines, repeatable groups, total), the reference and the payment status. Switch it on per mail with "Show cost overview in mail to us / to the customer"; both are off by default.
- Schema (FW-203): add two non-null boolean wizard-form columns `includeReceiptInAdminMail` and `includeReceiptInCustomerMail` with default `false`. Generate the migration in the host application; the bundle ships no migrations.
- BC (FW-203): custom `WizardFormInterface` implementations must add the matching getters and setters. `EmailNotifier` requires `PriceCalculatorInterface`.
- FW-107 / FW-106: fields inside a repeatable group row and options of choice fields can have their own visibility rule, using earlier fields of the same row (`@row`) or earlier top-level fields. Hidden row fields and options are hidden live per row, cleared when no longer valid, rejected on submit ("This choice is not available"), and left out of storage, prices, emails and exports.
- BC (FW-107 / FW-106): `ConditionEvaluatorInterface` gains `visibleRowFields()` and `hiddenOptionValues()`; `VisibilityMap::filter()` now returns values without hidden row fields and options. `WizardRepeatableGroupType` and `WizardRepeatableRowType` gain `condition_context` and `condition_step` options.
- FW-105: skip steps whose visibility rule is not met, forwards and backwards. The progress bar and stepper count visible steps only, "Back" is hidden without a visible previous step, and "Finish" replaces "Next" once no later step can appear. When "Next" only finds skipped steps the wizard completes instead of restarting. Answers in skipped steps are discarded on completion.
- BC (FW-105): `VisibilityMap` gains `isStepVisible()`; `WizardNavigatorType` gains the `is_last_step` and `can_move_back` options. Custom templates should use `form.vars.visible_steps` and the current step UUID instead of absolute step indexes.
- FW-103: add the visibility rule builder to the Sulu admin for fields and steps (`fw_condition` field type), store conditions through the admin API, and reject incomplete or invalid rules with HTTP 422. New steps get a client-generated id (`fw_uuid`) so rules can refer to them before the first save; ids already used by another wizard are rejected.
- BC (FW-103): `WizardStepInput` and `WizardStepFieldInput` gain a `conditions` argument and step ids must be UUIDs. Rebuild the Sulu admin after updating.
- FW-104: render hidden conditional fields with their rules and reveal them live with the new `condition` Stimulus controller. Hidden inputs are disabled so they are not posted, and the receipt refreshes when visibility changes. Fields are now ordered by position on the website.
- BC (FW-104): forms with conditional fields need the `condition` controller registered (see README); otherwise fields hidden on page load cannot appear. Custom form themes must render the `data-yw-condition*` and `hidden` row attributes, for example with `block('yw_condition_row_attributes')`.
- FW-101: add immutable condition sets, rules, field references and operators, a shared `ConditionEvaluatorInterface` and visibility map, and operator capabilities on field handlers. Runtime/UI enforcement remains in the following roadmap tickets.
- BC (FW-101): custom step and step-field models must implement `getConditions(): ?ConditionSet` and `setConditions(?ConditionSet): self`; direct `WizardFieldTypeHandlerInterface` implementations must add `getSupportedConditionOperators(): array`. Base-handler subclasses inherit a default.
- Schema (FW-101): add nullable JSON `conditions` columns to `fw_steps` and `fw_step_fields`, leaving existing rows null. Generate the migration in the host application; the bundle ships no migrations.
- FW-007: require `symfony/html-sanitizer` and `twig/intl-extra`; register safe editor-HTML sanitization and the currency filter used by receipt previews.
- BC (FW-007): signed payment return URLs expire after 24 hours; legacy signatures without expiration are rejected. Custom `WizardFormInterface` implementations must add `isPublished(): bool` and `setPublished(bool): self`. Custom HTML templates must sanitize editor content before rendering.
- Schema (FW-007): add a non-null boolean `published` wizard-form column with default `true`, preserving publication of existing forms. Generate the migration in the host application; the bundle ships no migrations.
- FW-006: added `PaymentStatus::Refunded` and `canTransitionTo()`. Custom status matches must handle the new case. Webhooks now acknowledge known and unknown transactions with an empty HTTP 200 body; provider mismatches return HTTP 404.
- BC (FW-005): `ReturnUrlServiceInterface::buildSignedFinalUrl()` now accepts a submission UUID as its second argument (`$submissionUuid`) and signs `fw_submission` instead of `fw_status`. Custom providers must pass the submission UUID. Previously issued status-only return URLs no longer complete a wizard.
- BC (FW-005): custom `WizardFormInterface` implementations must add getters and setters for `paymentPendingTitle`, `paymentPendingText`, `paymentFailedTitle` and `paymentFailedText`.
- Schema (FW-005): add four nullable wizard-form columns: `paymentPendingTitle` and `paymentFailedTitle` (string, 255), `paymentPendingText` and `paymentFailedText` (text). Generate the migration in the host application; the bundle ships no migrations.

- BC: custom `ReturnUrlServiceInterface` implementations must add `normalize(string): ?string`.

### Fixed
- FW-102: enforce field visibility before validation, discard hidden answers across all steps at completion, and exclude hidden values from receipts, payments, emails and CSV cells. Clear explicitly submitted empty steps and omitted receipt-preview checkbox values instead of restoring stale session data.
- Reuse the host application's tagged Twig Intl extension and register a fallback only when none exists, preventing duplicate extension registrations while preserving standalone receipt previews.
- FW-007: remove signed-URL debug logging, sanitize success messages, step instructions and email introductions, and reject public rendering, submissions and receipt previews for unpublished forms. Document host security configuration.
- FW-006: protect completed and refunded submissions from stale payment status updates, verify webhook provider ownership, and preserve status on provider errors. Full Mollie refunds are recorded explicitly and cannot be retried as failed payments.
- FW-005: resolve payment return screens from the provider status; show processing or failure messages and allow secure retries on the existing submission. Payment initiation failures no longer show success. Editors can customize payment result messages per wizard.

- Prevented external `return_to` URLs from redirecting visitors away from the site after completing a wizard or payment.
- Enforced Sulu permissions on form administration and protected CSV exports with the separate `yiggle.dynamic_form_wizard_submissions` context.
- Enforced repeatable-group row limits server-side, with a configurable global maximum of 50 rows by default.
- Prevented spreadsheet formula injection through submitted values and column headers in CSV exports.

## [0.2.0] - 2026-03-06

### Added

- `WizardReceiptInterface` for decoupled receipt handling
- `NotificationDispatcherInterface` for internal notification dispatching
- `WizardSubmissionCreatorInterface`
- `WizardPaymentInitiatorInterface`
- Translated CSV export headers
- UTF-8 BOM support for Excel compatible CSV exports

### Changed

- Refactored CSV export implementation to use explicit field mapping
- Improved testability of application services
- Clarified public API boundary across the bundle
- Marked internal classes with `@internal`

### Fixed

- Duplicate notification emails after submission completion

### Removed

- `WizardNotificationListener` in favor of a single Messenger-based processing pipeline

## [0.1.0] - 2026-03-05
- Initial release with basic form wizard functionality.
