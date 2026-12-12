# ADR 008: Extend the bundle through attributes, autoconfigured interfaces, replaceable models and template overrides only

## Status

Accepted (2026-11-27). Points 1 (the field type contract) and 3 (replaceable models) are amended by
[ADR 030](030-target-architecture-before-1-0.md): field types are built from parts, and a host keeps own data in
an entity of its own instead of replacing the form or submission model.

## Context

Hosts need their own field types and payment providers, their own data on forms and submissions, their own
columns and tabs in the Sulu admin, and their own markup. Up to v0.4.2 they did this by decorating or
subclassing whatever class happened to fit, so every refactoring could break a host, and two packages adding a
field type with the same key silently overwrote each other.

Symfony and Sulu already offer the mechanisms hosts know: attributes with autoconfiguration, tagged services,
service aliases, Doctrine `resolve_target_entities` and Twig template overrides. Sulu 3 lets hosts replace its
entities through object configuration (`sulu_*.objects`). The bundle should use these, and only these, so
there is a short, documented list of places a host may hook into.

## Decision

A host extends the bundle in exactly five ways. Every type named below is `@api` ([ADR 005](005-public-api-boundary.md))
and documented in `docs/developer/extending/`.

1. **Attributes for plug-ins with a key.** A class with `#[AsWizardFieldType('key')]` implementing
   `WizardFieldTypeHandlerInterface` is a field type; a class with `#[AsPaymentProvider('alias')]` implementing
   `PaymentProviderInterface` is a payment provider (Commerce only). The bundle turns the attribute into a tag
   (`AsWizardFieldType::TAG`, `AsPaymentProvider::TAG`) and collects the tagged services in an `@internal`
   registry (`WizardFieldTypeRegistry`, `PaymentProviderRegistry`). `UniqueTaggedKeysPass` fails the container
   build when two services claim the same key. `make:wizard-field-type` and `make:wizard-payment-provider`
   generate both.

2. **Autoconfigured interfaces for contributions without a key.** Implementing the interface is enough; its
   `#[AutoconfigureTag]` adds the service to the place that reads them:
   `FormSettingsSectionInterface` ([ADR 016](016-settings-sections-in-php.md)), `WizardFormListColumnInterface`,
   `SubmissionListColumnInterface`,
   `LifecycleMailTypeProviderInterface` and `PersonalDataSectionInterface`. Interfaces with the same mechanism
   that are `@internal` (for example `SubmittedDataProcessorInterface`, `MailContextProviderInterface`,
   `ProcessingSignalProviderInterface`) are seams between contexts, used by Commerce ([ADR 009](009-forms-core-commerce-optional.md)),
   not host extension points.

3. **Service aliases for single decisions.** Where the bundle needs exactly one answer, an `@api` interface is
   aliased to a default the host may replace or decorate: `CompletionGateInterface` (hold a finished submission;
   core `DirectCompletionGate`, Commerce `PaymentCompletionGate`) and `CaptchaVerifierInterface`. Domain events
   ([ADR 002](002-domain-events.md)) cover reacting to what happened; aliases cover changing what happens.

4. **Object configuration for own data on aggregate roots.** The two aggregate roots, form and submission, are
   replaceable the way Sulu 3 entities are. `yiggle_form_wizard.objects.<form|submission>.model` names an entity
   that extends `BaseWizardForm` / `BaseWizardSubmission` (validated in `config/definition.php`), and
   `.repository` an optional repository service. `YiggleFormWizardBundle::OBJECTS` lists both roots;
   `ResolveTargetEntitiesPass` maps `WizardFormInterface` / `WizardSubmissionInterface` to the configured class,
   and `ReplacedModelMetadataListener` turns the bundle's default entity into a mapped superclass so the host's
   entity keeps the bundle tables (`hive_forms`, `hive_submission`). Other entities are not replaceable. The bundle
   maps with attributes; a host maps its own fields in its own style
   ([ADR 012, amendment "attribute mapping"](012-bundle-owned-migrations.md#amendment-attribute-mapping)).

5. **Template overrides and a class map for markup.** Templates under `templates/<context>/` render semantic
   HTML with stable `yw-*` hook classes. A host styles them through `yiggle_form_wizard.theme.classes`,
   `theme.heading_level` and `theme.page_template`, adds mail designs through `yiggle_form_wizard.mail.templates`,
   and overrides any template through Symfony's `templates/bundles/YiggleFormWizardBundle/` mechanism. The
   template list, blocks, Twig functions and the JavaScript contract an override must keep are documented in
   `docs/developer/extending/`.

```mermaid
flowchart LR
    Host[Host code] -->|"#[AsWizardFieldType] / #[AsPaymentProvider]"| Registry[Registries]
    Host -->|implements autoconfigured interface| Tagged[Tagged collections]
    Host -->|aliases or decorates| Port[Single-answer ports]
    Host -->|objects.*.model| Models[Aggregate roots]
    Host -->|class map / override| Templates
    Host -.->|listens| Events[Domain events]
```

Anything else (decorating an `@internal` service, extending a non-`Base*` class, relying on a service id) is
unsupported and may break in any release.

## Consequences

*Positive.* Hosts have one page to read, and each extension point has a test-backed BC promise. Duplicate keys
fail at container build instead of at runtime. The bundle can refactor everything behind the registries and
ports. Model replacement follows the convention Sulu 3 users already know.

*Negative.* A host that needs a hook not on the list must ask for one; adding it is a minor release with a new
`@api` type. Only form and submission are replaceable; adding a root later means a new `OBJECTS` entry,
configuration node and migration notes. Template overrides are copied files and drift from the bundle's
templates over releases; the markup contract limits, but does not remove, that cost.

## Alternatives considered

- **Compiler-pass based extension (hosts tag services by hand).** Rejected: attributes and `#[AutoconfigureTag]`
  are the Symfony default and need no YAML; tags stay as the underlying mechanism.
- **Symfony event dispatcher for everything.** Rejected: events fit "something happened"; contributions with a
  return value (columns, sections, gates) read better as typed interfaces.
- **Doctrine inheritance (single table) for own data.** Rejected: it adds a discriminator column and forces the
  bundle to know host classes; target-entity resolution plus a mapped superclass keeps one table and no
  discriminator.
- **Framework-specific templates (Tailwind, Bootstrap).** Rejected: the class map works with any CSS framework,
  and a host that wants full control overrides the template.

## Affected contexts

`Form` (field types, admin sections and columns, form model), `Submission` (completion gate, captcha, list
columns, personal data, submission model), `Mail` (lifecycle mail types, mail templates), `Commerce` (payment
providers), `Shared` (object configuration, `UniqueTaggedKeysPass`); `templates/` of every context.

## Enforcement

- `tests/Unit/Shared/PublicApiTest.php` keeps every type named here `@api` and its signatures free of
  `@internal` types, and fails when `docs/developer/extending/` names an `@internal` type.
- `tests/Unit/Shared/Infrastructure/Symfony/DependencyInjection/Compiler/UniqueTaggedKeysPassTest.php` keeps
  duplicate keys a build error.
- `tests/Functional/Shared/ExtendedModelFunctionalTest.php` (kernel `tests/Kernel/ExtendedModelTestKernel.php`,
  fixtures in `tests/Fixtures/Extension/`) boots a host with replaced models and an own admin section.
- `config/definition.php` rejects a `model` that does not extend the `Base*` class when the container is built.
- "Only these five ways" itself is checked in code review: no tool can tell an intended extension point from an
  accidental one, which is why ADR 005 makes the accidental ones `@internal`.
