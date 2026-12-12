# ADR 007: Split the bundle into bounded contexts as vertical slices with one-way dependencies

## Status

Accepted (2026-11-27). Point 1 (the context list) superseded by
[ADR 031](031-contexts-after-the-commerce-split.md).

## Context

Up to v0.4.2 the bundle was laid out by technical layer (`Entity/`, `Service/`, `Controller/`, `EventSubscriber/`).
A change to payments touched five directories, and nothing stopped mail code from reaching into payment
internals or the domain model from calling Doctrine or Sulu. Payments could not be switched off because every
part of the bundle could depend on them.

Sulu 3 organises its own bundles as vertical slices (`Domain`, `Application`, `Infrastructure`, `UserInterface`
per bounded context). Hosts that extend Sulu already know that layout, and the bundle wires into Sulu's admin,
trash, activity and references, so following it keeps the two codebases readable side by side.

## Decision

1. **Contexts.** `src/` holds eight bounded contexts, each a top-level namespace under
   `Yiggle\FormWizardBundle\`:

   | Context | Owns |
   |---------|------|
   | `Shared` | Building blocks every context may use: Doctrine model replacement, compiler passes, setup checks. |
   | `Form` | The form definition: `WizardFormInterface`, steps, fields, field types, conditions, mail settings. |
   | `Submission` | The website wizard and what a visitor sends: `WizardSubmissionInterface`, flow, completion, export, privacy. |
   | `Upload` | Files uploaded through file fields and their storage. |
   | `Mail` | Confirmation, notification and lifecycle mails. |
   | `Webhook` | Outgoing webhooks and their attempts. |
   | `Processing` | Asynchronous work after completion (`ProcessSubmission`) and its monitoring. |
   | `Commerce` | Prices, discount codes, VAT and payments; optional ([ADR 009](009-forms-core-commerce-optional.md)). |

   `src/Message/ProcessSubmission.php` only holds the v0.4.2 `class_alias` and declares no class of its own.

2. **Layers inside a context.** Each context has up to four layers; a layer may use only the layers listed:

   | Layer | May use (same context) | Vendor code |
   |-------|------------------------|-------------|
   | `Domain` | `Domain` | Doctrine mapping, DBAL types, collections, `symfony/uid`, `symfony/validator` |
   | `Application` | `Domain` | as `Domain`, plus libraries that are not a framework (no Doctrine ORM/DBAL, Sulu, Twig, HttpFoundation, HttpKernel) |
   | `Infrastructure` | `Domain`, `Application` | anything |
   | `UserInterface` | `Domain`, `Application` | anything |

   `Infrastructure` and `UserInterface` never use each other: a controller reaches storage through an
   `Application` port, and an adapter never renders a page.

3. **Dependencies between contexts.** A context may use another context's `Domain` and `Application` layers,
   never its `Infrastructure` or `UserInterface`, and only in the direction of the context map:

   ```mermaid
   flowchart BT
       subgraph optional[Optional]
           Commerce
       end
       Processing --> Mail & Webhook & Submission & Upload & Form & Shared
       Commerce --> Processing & Mail & Webhook & Submission & Upload & Form & Shared
       Mail --> Submission & Upload & Form & Shared
       Webhook --> Submission & Upload & Form & Shared
       Submission --> Upload & Form & Shared
       Upload --> Form & Shared
       Form --> Shared
   ```

   The one exception is named in `deptrac.php` (`$extraAccesses`): `Commerce\UserInterface` may use
   `Submission\UserInterface`, because the payment step extends the website wizard's form types and flow.
   No core context depends on `Commerce`; core code that needs a price or a payment asks an `Application`
   port that Commerce implements ([ADR 009](009-forms-core-commerce-optional.md)).

4. **One composition root.** `YiggleFormWizardBundle` only wires: it imports `config/definition.php` for the
   configuration tree, `config/services/<context>.php` per context in `CONTEXTS` order (Commerce last, so it
   can replace core aliases) and every file in `config/prepend/` for configuration of other bundles. It is the
   only class allowed to reference every context. Templates follow the same split (`templates/<context>/`).

## Consequences

*Positive.* A change to one capability stays inside one directory. The domain has no framework in it, so it is
tested without a kernel. Commerce can be removed from the container without the core noticing. Hosts and
contributors find a class by asking which context owns the concept, the same question Sulu's own code answers.

*Negative.* Cross-context needs go through a port in the owning context's `Application` layer, which adds an
interface where a direct call would have been shorter. A concept that two contexts share must be placed in the
lower one (for example the payment profile port lives in `Form\Application\Commerce`), which sometimes reads
oddly. Moving a class between contexts is a namespace change; ADR 005 keeps that cheap for `@internal` types and
a breaking change for `@api` ones.

## Alternatives considered

- **Keep the layer-first layout.** Rejected: it gives no unit to switch off, and every rule about who may call
  whom lives only in reviewers' heads.
- **One Symfony bundle per context.** Rejected: hosts would register and configure up to eight bundles, and the
  contexts share one configuration tree, one migration set and one admin navigation.
- **Contexts without layers.** Rejected: without a `Domain` that is free of Doctrine ORM and Sulu the model is
  tied to the framework version, and the Sulu 3 layout hosts know would be lost.

## Affected contexts

All contexts; all layers.

## Enforcement

`composer deptrac` (`deptrac.php`, part of `composer qa` and the CI workflow) fails when a class uses a layer or context
the rules above do not allow, including vendor code per layer. `deptrac.baseline.yaml` must stay empty: a
violation is fixed or the rule is changed by a new ADR, never baselined. Placement of new top-level
directories under `src/` is checked in code review, because deptrac only sees the contexts it is told about.
