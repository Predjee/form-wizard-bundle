# ADR 005: Mark every type `@api` or `@internal` and let a test keep `@api` signatures closed

## Status

Accepted (2026-11-27), amended (2026-12-04, FW-960: implement and use-only interfaces, fewer model types)

## Context

Hosts extend the bundle through interfaces, attributes, events and configuration, and they name a few classes in
their own configuration: the bundle class in `config/bundles.php`, async messages in `framework.messenger.routing`
and the Sulu page controller in page templates. Before 0.5.0 the boundary existed only as tags: 58 types carried
`@api`, 320 carried `@internal`, and nothing checked that the two agreed. `WizardSubmissionRepository`, an `@api` base
class, implemented two `@internal` admin ports; `FormPaymentSettingsRepositoryInterface`, which UPGRADE.md tells hosts
to use, was `@internal` and returned an `@internal` value object; the docs told hosts to type-hint internal classes.
Without a check, every refactoring of an internal class could silently break a host.

## Decision

1. **Every type is marked.** Each class, interface, enum and trait under `src/` carries exactly one of `@api` or
   `@internal` in its class docblock. `@api` means the backward compatibility promise of the bundle applies to its
   name, namespace and non-`@internal` public members (protected ones too when the type is not `final`).
2. **The `@api` surface** is what a host implements, extends, listens to, reads or names in configuration:
   - extension-point interfaces with their registration attributes and base classes, all three in one namespace
     (`Form\Domain\FieldType` for field types, `Commerce\Application\Payment` for payment providers);
   - domain events and the value objects they carry ([ADR 002](002-domain-events.md));
   - the extendable models and repositories (`BaseWizardForm`, `BaseWizardSubmission`, their interfaces, factories
     and repositories) and the payment lookups `SubmissionPaymentRepositoryInterface` and
     `FormPaymentSettingsRepositoryInterface`. The parts of a form that only the admin edits (steps, fields, step
     fields, mail, availability and completion settings) are `@internal`, and so are the model methods that return or
     take them;
   - exceptions a host throws or catches, such as `InvalidWizardDefinition`;
   - `YiggleFormWizardBundle`.
3. **Name-only API.** Some classes are public only by name: the async messages `ProcessSubmission`, `SendStatusMail`
   and `SendWebhook` (routing), `CompleteWizard` (routing must exclude it) and `WizardContentController`
   (`<controller>` in page templates). Their class docblock says so after `@api`, and their constructor is
   `@internal`, so hosts route them but never build them.
4. **`@api` signatures are closed.** An `@api` type never exposes an `@internal` bundle type: not as parent, interface
   or trait, not in a parameter, return or property type, PHPDoc included (`list<T>`, `iterable<T>`, shapes). A member
   that must stay internal carries its own `@internal` tag. An `@api` class may implement an `@internal` port only
   when it tags every method of that port `@internal`, as `WizardSubmissionRepository` does for the admin list and
   CSV export ports.
5. **Docs name only `@api` types.** `docs/developer/extending/` and UPGRADE.md up to its class reference name only
   `@api` types. The class reference maps every v0.4.2 name, internal ones included, because host configuration may
   still mention them.
6. **Two kinds of `@api` interface.**
   - *Implement*: extension points a host implements, such as field types, payment providers, captcha verifiers,
     completion gates and settings sections. A new method is a major change, unless the extension point's abstract
     base class supplies it, in which case a minor release may add it to both.
   - *Use only*: models, repositories and services a host injects and calls. They carry `@use-only` next to `@api`.
     Hosts extend `BaseWizardForm`, `BaseWizardSubmission` and the Doctrine repositories and decorate the services;
     they never implement these interfaces from scratch. A minor release may add methods; removing or changing one
     stays a major change.
7. **Moved names keep working until the next major.** When a type moves, its old name stays as a deprecated
   `class_alias` and, for an attribute, is registered for autoconfiguration under both names.
8. **Admin write messages stay `@internal`.** The messages of [ADR 003](003-admin-writes-via-sulu-message-bus.md)
   are an implementation detail of the admin API; hosts change forms through the repositories and models.

## Consequences

*Positive.* Moving or renaming an `@internal` type cannot break a host that follows the docs, and the test names the
exact member when a change leaks one. Reviewers check one tag instead of reasoning about reachability.

*Positive.* The models can grow in minor releases, since hosts extend the base classes rather than implement the
interfaces, while every extension point still gives implementers a stable contract.

*Negative.* Promoting a type to `@api` pulls in every type in its signatures, so the surface grows in steps and each
step is a compatibility promise. `MigrationSchema` stays unmarked: migrations outside the autoloaded source use it,
and an `@internal` tag makes IDEs flag every migration. The test lists it as the only exception.

## Alternatives considered

- **A PHPStan rule.** Needs a custom rule class and PHPDoc type walking that `symfony/type-info` already does at
  runtime; a unit test over reflection gives the same guarantee with less code.
- **`final` instead of `@internal`.** `final` stops extension, not use: hosts could still type-hint and call any
  class.
- **Public message constructors.** Letting hosts dispatch `CompleteWizard` or the admin messages would freeze
  `WizardFlowData` and the admin input objects, which still change with the admin UI.

## Affected contexts

All contexts; every layer.

## Enforcement

`tests/Unit/Shared/PublicApiTest.php` fails when a type is unmarked or marked twice, when an `@api` type exposes an
`@internal` bundle type (native and PHPDoc types, resolved through `symfony/type-info`), and when
`docs/developer/extending/` or the PHP API part of UPGRADE.md names an `@internal` type.
`PublicApiTest` also allows `@use-only` only on `@api` interfaces and requires one
`was added to interface` regex per `@use-only` interface in `.roave-backward-compatibility-check.xml`, and none for
another interface, so `composer bc-check` accepts added methods there and still reports removed or changed ones.
`tests/Integration/Shared/LegacyExtensionPointNamesTest.php` keeps the moved names working.
`tests/Unit/Shared/DomainEventsTest.php` keeps every event `@api`.
