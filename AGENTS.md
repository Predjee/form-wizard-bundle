# AGENTS.md – yiggle/form-wizard-bundle

Sulu 3 bundle for multi-step forms with optional payment (Mollie), email notifications and CSV export.

## Stack
PHP 8.4, Symfony 7.4/8 (Form Flow, Messenger, Mailer, UX Turbo, Stimulus), Sulu 3 admin (XML form metadata, list builders), Doctrine ORM 2.20/3.

## Architecture (see docs/adr)
- `src/Domain`: entities, contracts, value objects. `src/Application`: services, use cases, events, DTOs. `src/Infrastructure`: Doctrine, Sulu admin, field type handlers, payment providers, notifiers. `src/Presentation`: web controllers, form types, Twig runtime.
- Field types: handlers with `#[AsWizardFieldType]` implementing `WizardFieldTypeHandlerInterface`. Price fields also implement `PriceAwareFieldTypeHandlerInterface`.
- Payment providers: `#[AsPaymentProvider(alias: '...')]` + `PaymentProviderInterface`, resolved via `PaymentProviderRegistry`.
- Notifiers: tag `yiggle_form_wizard.wizard_notifier` (`EmailNotifier`).
- Data model: WizardForm -> WizardStep -> WizardStepField -> WizardField (config as JSON). Submissions in `WizardSubmission` (data as JSON, keyed by step uuid).
- Prices are always calculated server-side by `PriceCalculator` (integer cents, no floats).
- Integration via events (`WizardSubmissionCreatedEvent`, `WizardSubmissionCompletedEvent`, `WizardPaymentInitiatedEvent`, `WizardPaymentFailedEvent`).

## Conventions
- Target PHP 8.4: production runs 8.4, so no PHP 8.5-only syntax or functions (local machines may run 8.5).
- `declare(strict_types=1)`, `final readonly` classes where possible, constructor injection.
- New public extension points get an interface in `Domain/Contract` or `Application/Contract`; implementations are `@internal`.
- Translations in `translations/*.nl.yaml` and `*.en.yaml` (domains `admin` and `yiggle_form_wizard`).
- The bundle ships no migrations: describe required schema changes in the PR/summary.
- Never trust JavaScript or the admin UI alone: every rule is validated server-side.

## Checks (must pass before finishing)
```bash
vendor/bin/phpunit
vendor/bin/phpstan analyse
vendor/bin/ecs check
vendor/bin/rector process --dry-run
```
Or all at once: `composer qa`.

## Admin UX rule: built for non-technical editors
- No technical terms in the admin UI: no `eq`, `AND/OR`, JSON, Twig, MIME types or field machine names.
- Conditions read as a sentence: "Show this field if [field ▾] [is ▾] [value ▾]". Every part is a dropdown where possible.
- Operator labels (NL): is, is niet, is een van, is geen van, is ingevuld, is leeg, is aangevinkt, is niet aangevinkt, is meer dan, is minder dan. Grouping: "alle" / "een van" – one level only, no nesting.
- Only offer valid choices: earlier fields only (by label, grouped per step), operators that fit the field type, option values from the source field.
- Show a readable summary badge for conditional fields; warn about rules pointing to deleted fields/options.
- Mail variables are inserted via a "Gegevens invoegen" button, never typed as tokens. User input is always HTML-escaped.
- New behaviour is off by default and works without extra configuration.

## Working on a ticket
- Tickets are named `FW-xxx`. Work locally on the current branch: one commit per ticket (`feat(FW-xxx): ...`), no new branches, never push.
- Read only the files relevant to the ticket; propose a short plan, then implement.
- Definition of done: all acceptance criteria met, unit tests for logic, a functional test for HTTP flows, README/docs updated, a CHANGELOG line added, BC breaks listed in CHANGELOG/UPGRADE.md.
- Keep the final summary short: what changed, which files, required migration (if any).

## Roadmap tickets
- All tickets live in `docs/tickets/`. The order and the progress checklist are in `docs/tickets/README.md`.
- When asked to "run the tickets" (or "voer de tickets uit"), follow the workflow in that README: always take the first unchecked ticket, never skip one.
