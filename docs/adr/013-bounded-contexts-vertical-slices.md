# ADR 013: Bounded contexts as vertical slices

## Status

Accepted (2026-11-24). Replaces the folder structure of ADR 001 and the placement rule of ADR 006. The layer
rules of ADR 001, the public API boundary of ADR 007 and the core/commerce split of ADR 012 stay in force.

## Context

ADR 001 organised `src/` by layer first. Over 0.4 to 0.7 feature folders grew inside those layers, but not
consistently, so the code follows neither model:

- **Two organising principles side by side.** Some folders are features (`Application/Mail`, `Export`,
  `Webhook`, `Commerce`), others are catch-all buckets (`Application/Service` with 15 unrelated classes,
  `Application/Contract` with 19 interfaces, `DTO`, `Data`, `View`, `Domain/Model`, `Domain/Contract/*`).
- **Commerce is split in three layers out of four.** The commerce domain (`DiscountCode`, `SubmissionPayment`,
  `Discount`, `Vat`, `PaymentSettings`, `PaymentStatus`, `PaymentProviderInterface`) sits in shared `Domain/`
  folders.
- **Dependency rule violations.** Entities reference Infrastructure repositories (`repositoryClass`), the domain
  uses `Application\View\WizardRenderVariant`, field type handlers in Infrastructure build Presentation form
  types.
- **Use cases in the wrong layer.** `Presentation/Web/Service/WizardRuntime` drives the wizard flow;
  `Infrastructure/Sulu/Admin/Service/WizardFormAggregateUpdater` is the admin's save use case.
- **Folders outside any layer:** `Message/`, `Support/` (including PHPStan dev code in `src/`).
- **Synonyms:** mail vs notification over four folders; uploads/storage over four.
- **Oversized classes:** `EmailNotifier` (619 lines), `YiggleFormWizardBundle` (601), `FormWizardAdmin` (387).
- **Home-grown versions of Symfony features:** `EventBusInterface` wraps the event dispatcher; registries build
  their own map from a tagged iterator (instantiating every handler) instead of a service locator; time comes from
  `new \DateTimeImmutable()` instead of a clock.
- **Extensibility that does not work.** Every entity has an interface, `resolve_target_entities` and factories
  exist, but the entities are concrete `#[ORM\Entity]` classes (Doctrine does not allow a host to subclass them),
  the mapping is hard-coded, the admin calls `new WizardForm()` and 15 files use the concrete classes. Hosts pay
  for a public model API (`WizardFormInterface` has 37 methods, each addition a BC break) without being able to
  extend anything.
- **Frontend without structure.** `assets/admin` is grouped by Sulu extension type, `assets/controllers` mixes
  controllers and rule logic, one 1,242-line stylesheet, templates grouped regardless of context.
- **Nothing enforces the rules**, which is how the above crept in.

Symfony and Sulu are hard dependencies of this bundle. The goal is not framework independence but a strict,
predictable structure that uses the frameworks' own tooling and conventions. 0.7.0 is not tagged yet, so this is
the cheapest moment to settle it.

## Decision

### 1. Contexts first, layers inside, following Sulu 3

`src/` is divided into bounded contexts. Each context uses the layout of Sulu 3's own packages (`page`,
`snippet`, `article`, `route`), so Sulu developers find their way immediately:

```
src/
  <Context>/
    Domain/
      Model/            entities, embeddables, value objects, enums (+ entity interfaces, see §5)
      Repository/       repository interfaces
      Event/            domain and integration events
      Exception/
    Application/
      Message/          Messenger messages (use case requests)
      MessageHandler/
      <Role>/           named application services grouped by role, e.g. Condition/, Pricing/, Export/
    Infrastructure/
      Doctrine/         repositories, types, migrations helpers
      Sulu/             admin, content, metadata integrations
      Symfony/          DI attributes, routing, console, scheduler, Twig runtime
      <Provider>/       external integrations, e.g. Mollie/, Turnstile/, Flysystem/
    UserInterface/
      Controller/       website and admin controllers
      Form/             Symfony form types
      Twig/             extensions and components
      Command/          console commands
  YiggleFormWizardBundle.php
```

A context creates only the folders it needs. Technical folder names are fine inside a layer of one context;
catch-all folders that mix contexts or roles (`Service`, `Contract`, `Helper`, `Util`, `Manager`, `DTO`, `Data`)
are not used anywhere.

### 2. Contexts

| Context      | Owns                                                                                             |
|--------------|--------------------------------------------------------------------------------------------------|
| `Shared`     | Shared kernel only: money and formatting. No business rules, no wrappers around Symfony.         |
| `Form`       | Form definition: form, steps, fields, field types and their registry, conditions, render variant, form settings (embeddables), admin editing. Owns the core extension points: `CompletionGateInterface`, `PriceCalculatorInterface`, price/receipt-aware field type contracts, lifecycle mail types. |
| `Submission` | Runtime: wizard flow and session state, prefill, captcha, completion, lifecycle (`SubmissionStatus`), capacity and closing date, retention/purge, export, admin submission views. |
| `Upload`     | Temporary and final file storage, download URLs.                                                 |
| `Mail`       | Mail settings, receivers, extra texts, status/lifecycle mails, branding, sent-mail log. "Mail" is the only term; "notification" is not used. |
| `Webhook`    | Outgoing webhooks and the attempt log.                                                           |
| `Processing` | Read-only operations dashboard (queue, failed messages, unconfirmed submissions, open payments). |
| `Commerce`   | Pricing, receipt, discount codes, VAT, currency, payments and providers, retry. Optional module (ADR 012). |

### 3. Dependency rules

Between contexts:

- `Shared` depends on no context. `Form` depends on `Shared`.
- `Upload` depends on `Form` and `Shared`. `Submission` depends on `Form`, `Upload` and `Shared`: the wizard runtime
  stores, finalises, exports and purges uploads, while `Upload` never needs a submission (amended 2026-11-24).
- `Mail` and `Webhook` depend on `Submission`, `Form`, `Upload` and `Shared`.
- `Processing` may read any context, through its `Domain` and `Application` only.
- `Commerce` may depend on every core context. **No core context depends on `Commerce`.** Commerce plugs into
  the core's extension points (§4).
- A context uses another context's `Domain` and `Application` only, never its `Infrastructure` or
  `UserInterface`. One exception: `Commerce\UserInterface` may use `Submission\UserInterface`, because Commerce
  extends the website wizard (form type extensions on the step and row types, the receipt preview reusing prefill
  and spam guard) and those types have no meaning outside that UI (amended 2026-11-25).
- The owner of a contract owns the types in its signature.

Inside a context:

- `Domain` depends only on `Domain` code and on Doctrine mapping, Doctrine Collections, Symfony Uid and Symfony
  Validator attributes. No `repositoryClass` pointing at Infrastructure (repositories are registered as
  services).
- `Application` depends on `Domain` and may use Symfony components directly (Messenger, EventDispatcher, Clock,
  Mailer, Translation). It does not depend on Doctrine ORM, Sulu, HTTP or Twig.
- `Infrastructure` and `UserInterface` depend on `Application` and `Domain`, never on each other.

### 4. Use Symfony and Sulu tooling, do not rebuild it

- Events go through `EventDispatcherInterface`; asynchronous work through Messenger. `EventBusInterface` and
  `SymfonyEventBus` are removed.
- Plugin registries are service locators: `#[AutoconfigureTag]` on the contract, `#[AsTaggedItem]` /
  `#[AutowireLocator(tag, indexAttribute: …)]` on the consumer. Duplicate keys fail at container compile time;
  handlers are instantiated lazily. A registry class remains only where it adds behaviour beyond lookup.
- Time comes from `symfony/clock` (`ClockInterface`).
- Hosts extend behaviour with Symfony means: tagged services and attributes, events, and `decorates`.
- **An interface exists only when there is a concrete reason:** more than one implementation, a host extension
  point, or a test seam that cannot be met otherwise. Single-implementation interfaces without one of those
  reasons are removed.

### 5. Extending data: Sulu-style object configuration on the aggregate roots

The two aggregate roots hosts may need to extend with their own data, `WizardForm` and `WizardSubmission`,
follow the pattern Sulu uses for its own extendable entities:

- The bundle ships them as `#[ORM\MappedSuperclass]` base classes plus a default concrete entity.
- Configuration `yiggle_form_wizard.objects.form.model` / `objects.submission.model` (and `.repository`) lets a
  host register `App\Entity\WizardForm extends BaseWizardForm` with its own columns.
- `resolve_target_entities` and the Doctrine mapping are built from that configuration.
- Instances are created only through a factory that uses the configured class and loaded only through the
  repository interface. No `new WizardForm()`, no concrete classes in type hints.
- `WizardFormInterface` and `WizardSubmissionInterface` stay as type-hint contracts. The documentation states:
  extend the base class, do not implement the interface yourself. The bundle may add methods in minor releases.
- The Sulu admin offers an extension point to add fields to the form settings (form metadata), so extended data
  can be managed.
- A functional test extends both entities with an extra field and persists and reloads them, so the extension
  path cannot silently break again.

Steps, fields, step fields and the receipt are internal parts of their aggregate: their interfaces and factories
are removed. Field types and their configuration are the extension point there; `WizardReceipt` is a value
object.

Summary of the extension surface: **behaviour** through Symfony tooling (§4), **data** through object
configuration on the two aggregate roots, **presentation** through template overrides, variants and the class
map. Everything else is `@internal` and may change without notice.

### 6. Code standards

- `declare(strict_types=1)` everywhere. Classes are `final` unless they are a base class of §5 or a documented
  extension point; services and value objects are `readonly` where possible.
- One responsibility per class; classes over ~250 lines are a review signal.
- The bundle class (`AbstractBundle`) only wires. The configuration tree moves to `config/definition.php`
  (`$definition->import()`), services to `config/services/<context>.php`. Each context registers its own Sulu
  `Admin` class.
- Public API (ADR 007) is marked `@api`, everything else `@internal`.
- PHPStan level 8. `tests/` mirrors `src/` per context and layer.

### 7. Frontend follows the same contexts

- **Templates:** `templates/<context>/…` (e.g. `form/`, `submission/`, `commerce/`, `mail/`); partials prefixed
  `_`.
- **Stimulus controllers:** `assets/controllers/<context>/`. Controllers only wire the DOM; rules and
  calculations live in plain ES modules next to them. Controller identifiers in `assets/package.json` stay
  unchanged, so host markup keeps working.
- **Sulu admin JS:** `assets/admin/<context>/` with the Sulu extension types inside (`fields/`,
  `toolbarActions/`, `views/`); shared building blocks in `assets/admin/shared/`. `index.js` only calls one
  `register<Context>()` per context.
- **Styles:** one file per BEM block under `assets/styles/<context>/`, combined by a single entry file, provided
  AssetMapper resolves the imports without a request waterfall; otherwise one file with a section per block. The
  `yw-` hooks and `yw_class()` stay the theming contract.
- Sulu metadata (`config/forms`, `config/lists`) and translations keep the framework's locations; file names and
  translation keys are prefixed per context.

### 8. Enforcement

Deptrac (dev dependency) checks §3 in CI. It starts with a baseline of today's violations; every migration
ticket must shrink it, and it must be empty before 0.7.0 is tagged.

## Consequences

- One rule answers "where does this go": the context that owns the concept, then the layer, then the Sulu
  folder name.
- Commerce becomes one folder in `src/`, `templates/` and `assets/`; conditional loading (ADR 012) relies on the
  `Commerce` namespace alone.
- Entity extension becomes a real, tested feature instead of a promise, with a smaller public model API.
- Large breaking change for hosts that use internals or override templates. `UPGRADE.md` gets a full class and
  template mapping; a Rector rename set is optional and only added once there are more hosts. Host template
  overrides under `templates/bundles/YiggleFormWizardBundle/` move to the new paths.
- **Messenger:** serialized messages carry class names. Moved message classes keep a `class_alias` for one
  release, and the upgrade notes say to drain the queue (and retry or remove failed messages) before deploying.
- Doctrine mapping changes from one entity directory to one per context plus the object configuration. Table
  names are explicit, so the moves need no schema change; turning the roots into mapped superclasses does not
  either.
- The work is split into tickets FW-703a and onwards, each with its tests, PHPStan and a smaller Deptrac
  baseline, committed separately.
