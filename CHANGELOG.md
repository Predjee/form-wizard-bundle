# Changelog

All notable changes to this project will be documented in this file.

---

## [Unreleased]

### Changed

- BC: custom `ReturnUrlServiceInterface` implementations must add `normalize(string): ?string`.

### Fixed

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
