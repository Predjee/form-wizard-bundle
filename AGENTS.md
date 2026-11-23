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

## Language
- Everything in the repository is English: code, identifiers, comments, tests, commit messages, CHANGELOG, README, docs and ADRs.
- The only exception is user-facing text, which never lives in code: it goes into `translations/*.en.yaml` and `translations/*.nl.yaml` (always both).
- Tickets in `docs/tickets/` are written in Dutch; read them, but write all output in English.

## Comments
- Write self-explanatory code: clear names, small methods, types. No comments that repeat what the code says.
- Only comment the *why* when it is not obvious from the code (a workaround, a security reason, a non-obvious constraint), in one or two lines.
- No commented-out code, no section-divider comments, no `// TODO` without a ticket id.
- PHPDoc only where it adds type information PHPStan needs (generics, array shapes) or documents a public extension point.
- Architecture and design decisions go into `docs/adr/`, usage into `README.md` or `docs/`, not into inline comments.

## Conventions
- Target PHP 8.4: production runs 8.4, so no PHP 8.5-only syntax or functions (local machines may run 8.5).
- `declare(strict_types=1)`, `final readonly` classes where possible, constructor injection.
- New public extension points get an interface in `Domain/Contract` or `Application/Contract`; implementations are `@internal`.
- Translations in `translations/*.nl.yaml` and `*.en.yaml` (domains `admin` and `yiggle_form_wizard`).
- The bundle ships no migrations: describe required schema changes in the commit message and final summary.
- Never trust JavaScript or the admin UI alone: every rule is validated server-side.
- Condition logic exists twice (`ConditionEvaluator` and `assets/controllers/condition_rules.js`): change both and add a case to `tests/Fixtures/condition-cases.json`.

## Checks (must pass before finishing)
```bash
vendor/bin/phpunit
vendor/bin/phpstan analyse
vendor/bin/ecs check
vendor/bin/rector process --dry-run
node --test 'tests/js/*.test.mjs'
```
Or all at once: `composer qa`.

## Admin UX rule: built for non-technical editors
- No technical terms in the admin UI: no `eq`, `AND/OR`, JSON, Twig, MIME types or field machine names. Exception: the **Processing** dashboard (FW-505) is for technical roles and may name transports, exceptions and commands.
- Conditions read as a sentence: "Show this field if [field ▾] [is ▾] [value ▾]". Every part is a dropdown where possible.
- Operator labels (translation keys, EN/NL): is / is, is not / is niet, is one of / is een van, is none of / is geen van, is filled in / is ingevuld, is empty / is leeg, is checked / is aangevinkt, is not checked / is niet aangevinkt, is more than / is meer dan, is less than / is minder dan. Grouping: "all" / "any" ("alle" / "een van"), one level only, no nesting.
- Only offer valid choices: earlier fields only (by label, grouped per step), operators that fit the field type, option values from the source field.
- Show a readable summary badge for conditional fields; warn about rules pointing to deleted fields/options.
- Mail variables are inserted via an "Insert data" button (NL: "Gegevens invoegen"), never typed as tokens. User input is always HTML-escaped.
- New behaviour is off by default and works without extra configuration.

## Working on a ticket
- Tickets are named `FW-xxx`. Work locally on the current branch: one commit per ticket with an English Conventional Commits message (`feat(FW-xxx): ...` or `fix(FW-xxx): ...`), no new branches, never push.
- Read only the files relevant to the ticket; propose a short plan, then implement.
- Definition of done: all acceptance criteria met, unit tests for logic, a functional test for HTTP flows, README/docs updated, a CHANGELOG line added, BC breaks listed in CHANGELOG/UPGRADE.md.
- Keep the final summary short: what changed, which files, required migration (if any).

## Roadmap tickets
- All tickets live in `docs/tickets/`. The order and the progress checklist are in `docs/tickets/README.md`.
- When asked to run the tickets (in any language, e.g. "voer het volgende ticket uit"), follow the workflow in that README: always take the first unchecked ticket, never skip one.
