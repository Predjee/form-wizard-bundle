# ADR 030: Settle the target architecture before 1.0, and land every host-visible break in 0.6

## Status

Accepted (2026-12-10). Amends [ADR 007](007-bounded-contexts-as-vertical-slices.md) (the context list),
[ADR 008](008-extension-model.md) (point 3, replaceable models, and point 1, the field type contract) and
[ADR 009](009-forms-core-commerce-optional.md) (`CommerceFeature` in the core). Each amendment is written out in the
ADR of the step that carries it out, which supersedes the affected point.

## Context

Yiggle Hive becomes an open-source bundle that others build on. From 1.0 its `@api` surface is a promise; before 1.0
it is not ([ADR 005](005-public-api-boundary.md) keeps the boundary, not the stability). The code that grew from the
form wizard works, but its structure carries its history:

- **The core branches on commerce.** `Form\Application\Commerce\CommerceFeature` is used in twelve classes outside
  `Commerce`: `FormAdmin`, `FieldMetadataFactory`, `WizardRuntime`, `FormWizardExtension`, `SampleSubmissionFactory`,
  `ExportFilterFactory`, `SubmissionCsvExporter`, `SubmissionsList`, `MailVariableBuilder`, `AdminMailSection`,
  `CustomerMailSection` and `WebhookPayloadBuilder`. Each asks "is commerce on, does this form cost money" and takes
  another path. Every new optional slice (Catalog, Shop) would add the same branches: the core is not closed for
  modification.
- **Price fields live in the core.** `ChoiceWithPriceFieldTypeHandler`, `QuantityWithPriceFieldTypeHandler`,
  `RadioWithPriceFieldTypeHandler` and `CheckboxWithPriceFieldTypeHandler` sit in `Submission\UserInterface`, next
  to the plain field types.
- **One field type is one class with many roles.** `WizardFieldTypeHandlerInterface` lives in `Form\Domain`, its
  implementations in `Submission\UserInterface`. A handler opts into behaviour through up to twelve marker
  interfaces (`PriceAwareFieldTypeHandlerInterface`, `ItemizedPriceFieldTypeHandlerInterface`,
  `ReceiptAwareFieldTypeHandlerInterface`, `PrefillableFieldTypeInterface`, `FixedOptionsFieldTypeInterface`, …) and
  holds rendering, validation, admin metadata, export and pricing in one place. It is the contract hosts extend most,
  and the hardest to keep stable.
- **The model is set from outside.** `BaseWizardForm` has 13 public setters, `BaseWizardSubmission` 8,
  `WizardStepField` 8. Invariants live in services next to the model (`WizardDefinitionValidator`, 308 lines).
- **A submission depends on the live definition.** Submission data is JSON keyed by step uuid; labels, options and
  prices are read from the form as it is today. When an editor changes a form, old submissions export, mail and
  refund against the new definition.
- **Replaceable models freeze the domain.** `objects.<form|submission>.model` makes `BaseWizardForm`,
  `BaseWizardSubmission` and their interfaces `@api`, including their setters, so every domain improvement after 1.0
  is a BC break.
- **`Commerce` is a context of contexts.** 273 files, about 19,000 lines: pricing, discounts, tax, payment
  providers, orders, invoices, refunds, shop settings, privacy and retention. Catalog and Shop
  ([ADR 023](023-one-package-with-catalog-and-shop.md)) build on top of it.
- **The domain language is the old product name.** `WizardForm`, `WizardStepField`, `WizardRuntime`,
  `FormWizardExtension`, `#[AsWizardFieldType]` name a wizard; the product is Hive and the concepts are form, step,
  field and submission.

0.6 is not released. It already breaks host code (package name, namespaces, `hive_*` tables), so hosts migrate
once anyway. Every host-visible change after 0.6 is a second and third migration for the same hosts, and every
structural change after 0.7 and 0.8 also moves the Catalog and Shop code built on the current shape.

## Decision

### 1. Quality over preservation until 1.0

Before 1.0 the only measure for a structural change is whether it makes Hive correct, extensible and coherent.
Backward compatibility is not a constraint and existing ADRs are not fixed: a better design supersedes them through a
new ADR. Two limits stay:

- **No data is lost.** Persistence changes follow [ADR 012](012-bundle-owned-migrations.md): guarded steps in the
  release's one migration, covered by `MySqlMigrationTest`, with existing rows converted, never dropped.
- **No compatibility layer.** A rename or move ships without aliases, bridges or deprecations, also for host-facing
  names (classes, configuration, commands, Twig): an UPGRADE.md step and, for PHP, the Rector set describe the
  migration, and keeping a host compatible is the host's work. Only stored data is migrated
  (decided 2026-12-10, which removed the bridge `Shared\Infrastructure\Compat` of the Yiggle Hive rename).

From 1.0 the `@api` surface follows semantic versioning; a new `@api` type is designed for that from the start.

### 2. Contexts follow the domain

| Context | Owns |
|---------|------|
| `Shared` | Building blocks every context may use: money, tax core, clock, ids, migration helpers. |
| `Form` | The form definition: form, steps, fields, field type definitions, conditions. |
| `Submission` | Filling in and storing a form: flow, answers, completion, export, privacy, capacity. |
| `Upload` | Files sent through file fields and their storage. |
| `Notification` | Telling someone about a fact: lifecycle mails and outgoing webhooks (today `Mail` and `Webhook`). |
| `Processing` | Asynchronous work after completion and its monitoring. |
| `Pricing` | What something costs: price fields, price lines, totals. |
| `Discount` | Discount codes and series. |
| `Tax` | Tax regimes and decisions around the neutral core of [ADR 029](029-tax-regimes-around-a-neutral-core.md). |
| `Payment` | Payment attempts and providers (`#[AsPaymentProvider]`, Mollie). |
| `Ordering` | Orders, invoices, refunds and shop settings. |
| `Catalog`, `Shop` | As [ADR 023](023-one-package-with-catalog-and-shop.md). |

The core is `Shared`, `Form`, `Submission`, `Upload`, `Notification` and `Processing`. Money contexts depend on the
core, never the reverse; one switch per optional group stays as in [ADR 009](009-forms-core-commerce-optional.md).

### 3. The core offers extension points; optional contexts contribute

The core never asks whether an optional context is on. Where a screen, a document or a payload can carry more, the
core owns an autoconfigured contributor interface and renders what the registered contributors give it. With an
optional context switched off there is simply no contributor.

```mermaid
flowchart LR
    subgraph Core
        Export[Submission export] --> C1[ExportColumnContributor]
        Mail[Notification variables] --> C2[MailVariableContributor]
        Hook[Webhook payload] --> C3[WebhookPayloadContributor]
        Admin[Form admin] --> C4[AdminContributor]
        Flow[Submission flow] --> C5[FlowStepContributor]
    end
    Pricing -.implements.-> C1 & C2 & C3 & C4
    Payment -.implements.-> C5
    Host[Host integration] -.implements.-> C1 & C3
```

The same interfaces are the integration surface for hosts (a CRM export column, an extra webhook field). They are
`@api` and documented in `docs/developer/extending/`. `CommerceFeature` leaves the core; a per-form question that
only money contexts can answer ("does this form collect a payment") is a port in the core with a neutral default,
as [ADR 009](009-forms-core-commerce-optional.md) already does for `PriceCalculatorInterface`.

### 4. A field type is a definition plus collaborators per concern

A field type is a `FieldTypeDefinition` in `Form\Domain`: its key, configuration schema, value normalisation,
validation rules and the condition operators it supports. Each other concern is a separate, optional collaborator
for that key: website rendering (Symfony Form), admin metadata, export and display formatting, and, in `Pricing`,
the price contribution. One attribute registers the parts under the key; a missing part falls back to a neutral
default. Price fields move to `Pricing` and register there. The marker interfaces disappear.

### 5. Names are the domain language

Types drop the `Wizard` prefix where it names the old product: `Form`, `Step`, `Field`, `StepField`, `Submission`,
`#[AsFieldType]`, `SubmissionFlow`, and so on. Database tables keep their `hive_*` names; only PHP, Twig function and
service names change.

### 6. Entities are final; hosts extend around them

Entities are `final`, `@internal`, and changed only through intention-revealing methods. Replaceable models
(`objects.*.model`, `ResolveTargetEntitiesPass` for them, `ReplacedModelMetadataListener`, `Base*` classes) are
removed. A host that needs extra data per form or submission maps its own entity with a relation to it, listens to
domain events, or uses the contributors of point 3. The `@api` read side is a small set of interfaces or read
models that do not expose setters.

### 7. Aggregates guard their invariants; a submission keeps what it was answered against

`Form` is the aggregate root of steps, fields and conditions; changes go through methods such as `addStep()`,
`moveField()` and `attachCondition()` that enforce the rules `WizardDefinitionValidator` checks today. A submission
stores a snapshot of the definition it was answered against (labels, options, prices, versioned) and typed answers
per field. Export, mails, webhooks and refunds read the snapshot, not the live form. The migration builds the
snapshot for existing submissions from the current definition, and marks it as reconstructed.

### 8. Order of work

All host-visible changes land in 0.6, so hosts migrate once and 0.7 and 0.8 build on the final shape. Mechanical
moves come first, so the design work after them lands in its final place under its final name:

1. This ADR.
2. The contexts (point 2): `Commerce` split, `Mail` and `Webhook` merged into `Notification`, every `@api` type in
   its final namespace. Moving `@internal` code between the new contexts may continue in 0.7 before Catalog starts.
3. Names (point 5), with Rector rules for hosts.
4. Contributors replace `CommerceFeature` in the core (point 3).
5. The field type contract (point 4), with price fields moved to `Pricing`.
6. Final entities and aggregates (points 6 and 7, first half).
7. Submission snapshots and typed answers (point 7, second half), with the data migration.

Each step has its own ADR that supersedes the points it replaces, and its own commits.

## Consequences

### Positive

- The core is closed for modification: Catalog, Shop and host integrations add contributors instead of branches.
- The field type contract, the most extended `@api`, gets small parts that can stay stable after 1.0.
- Invariants live on the model, so they hold in every entry point and are unit-testable without services.
- Old submissions keep their meaning after a form changes: correct exports, mails and refunds.
- Contexts small enough to read and review, with deptrac rules that say something.
- Hosts migrate once, in 0.6.

### Negative

- 0.6 is later; it carries a large refactor and a data migration of every submission.
- Hosts that replaced `BaseWizardForm` or `BaseWizardSubmission` must move their fields to a related entity. The
  UPGRADE.md step describes how; the migration keeps the data in place.
- Many renamed types for hosts, without aliases: the Rector set in the release reduces the work.
- Reconstructed snapshots of submissions from before 0.6 reflect the definition at migration time, not at
  submission time.

## Alternatives considered

- **Release 0.6 as it is and restructure in a 0.7 architecture release.** Hosts migrate twice, and the Catalog work
  waits either way. Chosen against because 0.6 already breaks host code.
- **Spread the changes over 0.7 and 0.8 next to Catalog and Shop.** New code would be built on contracts that are
  about to change, and every release would break hosts again.
- **Keep replaceable models.** It is the Sulu habit, but it freezes every setter of the aggregate as `@api`.
  Relations, events and contributors cover the host needs without that cost.
- **Keep the handler with marker interfaces and only move price fields.** Smaller change, but the most extended
  contract keeps growing by interface, and every new concern touches every handler.
- **Keep submissions bound to the live definition and forbid editing a form with submissions.** Editors need to fix
  typos and add options on live forms; locking is a worse editor experience than a snapshot.

## Affected contexts

All: `Shared`, `Form`, `Submission`, `Upload`, `Mail`, `Webhook`, `Processing`, `Commerce`, and the planned
`Catalog` and `Shop`.

## Enforcement

- deptrac: core contexts may not depend on any money context (`deptrac.php`). `CommerceFeature` passes that rule
  today only because it sits in `Form\Application`; a test lists the core's ports to money contexts and fails on a
  new one that is not a neutral-default port.
- `tests/Unit/Shared/PublicApiTest.php`: no `@api` type exposes an entity class or a setter.
- `MySqlMigrationTest`: the migration converts existing rows, including the submission snapshot.
- Code review: the per-step ADRs and point 1, since no tool can judge whether a break measurably improves the design.
