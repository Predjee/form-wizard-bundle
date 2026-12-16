# Architecture Decision Records

> **Who is this for:** contributors and integrators who want to know *why* the bundle is built the way it is.
> **What you will know:** which decisions are in force, where each one is enforced, and when a change needs a new ADR.

An ADR records one architectural decision: the problem, the choice, what it costs and what keeps it true. The code
shows *what* the bundle does; the ADRs explain *why*, so the reasoning survives refactors and new contributors do not
reopen settled questions without new arguments.

## Index

| ADR | Title | Status | Contexts |
|-----|-------|--------|----------|
| [001](001-one-language-per-form.md) | One language per form, without draft/live stages | Accepted | `Form`, `Mail`, `Submission`, `Commerce`, `Webhook` |
| [002](002-domain-events.md) | Publish lifecycle facts as synchronous domain events in `<Context>/Domain/Event` | Accepted | `Submission`, `Commerce`, `Webhook` |
| [003](003-admin-writes-via-sulu-message-bus.md) | Send admin writes as messages over `sulu_message_bus` | Accepted | `Form`, `Commerce` |
| [004](004-sulu-activity-trash-references.md) | Integrate forms with Sulu Activity, Trash and References | Accepted | `Form`, `Submission` |
| [005](005-public-api-boundary.md) | Mark every type `@api` or `@internal` and let a test keep `@api` signatures closed | Accepted | all |
| [046](046-invoices-get-their-own-context.md) | Give invoices their own context, laid out from zones and blocks | Accepted | `Invoicing`, `Ordering`, `Payment`, `Tax` |
| [045](045-invoices-and-customer-account-get-their-own-release.md) | Give invoices and the customer account a release of their own | Accepted | `Ordering`, `Catalog`, `Shop`, `Crm`, `Account` |
| [044](044-rate-limits-use-symfony-rate-limiter.md) | Count rate limits with Symfony RateLimiter | Accepted | `Shared`, `Submission`, `Discount`, `Notification`, `Tax` |
| [006](006-security-model.md) | Treat every website request as untrusted visitor input and secure each surface on the server | Accepted | `Submission`, `Upload`, `Commerce`, `Mail`, `Webhook`, `Form` |
| [007](007-bounded-contexts-as-vertical-slices.md) | Split the bundle into bounded contexts as vertical slices with one-way dependencies | Accepted | all |
| [008](008-extension-model.md) | Extend the bundle through attributes, autoconfigured interfaces, replaceable models and template overrides only | Accepted, amended by 030 | `Form`, `Submission`, `Mail`, `Commerce`, `Shared` |
| [009](009-forms-core-commerce-optional.md) | Keep forms and mails as the core and make Commerce an optional context the core never depends on | Accepted | `Commerce`, `Form`, `Submission` |
| [010](010-asynchronous-submission-processing.md) | Store the submission in the request and send mails and webhooks through Messenger afterwards | Accepted | `Submission`, `Mail`, `Webhook`, `Processing`, `Commerce` |
| [011](011-one-condition-evaluator.md) | Evaluate visibility conditions with one evaluator on the server and a tested port in the browser | Accepted | `Form`, `Submission`, `Mail`, `Webhook`, `Commerce` |
| [012](012-bundle-owned-migrations.md) | Ship the schema as bundle migrations with explicit column names and keep Doctrine behind repository interfaces | Accepted | all with persistence |
| [013](013-frontend-assets-per-context.md) | Ship website assets for AssetMapper without a build and admin assets as a Sulu admin package | Accepted | `Submission`, `Commerce`, `Form`, `Mail`, `Processing`, `Shared` |
| [014](014-visual-form-builder.md) | Build the visual form builder as a Sulu field type that edits the existing `steps` value | Accepted | `Form`, `Submission` |
| [015](015-settings-screens-for-editors.md) | Build every form settings screen as task-based tabs on Sulu form metadata, in the builder's pattern | Accepted, rendering superseded by 024 | `Form`, `Mail`, `Webhook`, `Commerce`, `Submission`, `Shared` |
| [016](016-settings-sections-in-php.md) | Define every form settings section, admin list and admin form in PHP | Accepted | `Form`, `Mail`, `Commerce`, `Webhook`, `Submission`, `Processing` |
| [017](017-admin-follows-editor-tasks.md) | Show the state first and open details on demand, in tabs that follow the editor's tasks | Accepted, extended by 022, point 3 superseded by 024 | `Form`, `Mail`, `Commerce`, `Webhook`, `Submission`, `Shared` |
| [018](018-form-pages-and-http-cache.md) | Share only a visitor's first view of a form page, and clear it when the form changes | Accepted | `Form`, `Submission` |
| [019](019-order-in-core-shop-in-bridge-product-in-pim.md) | The bundle owns the order, a shop bridge owns the shop, the PIM owns the product | Accepted, amended by 021 and 023 | `Commerce`, `Form`, `Submission`, `Mail`, `Webhook`, `Shared` |
| [020](020-frontend-contract.md) | The server decides, the browser shows, and the frontend holds to a written contract | Accepted | `Submission`, `Commerce`, `Form`, `Mail`, `Shared` |
| [021](021-shop-settings-and-tax-rates.md) | Settle each commerce setting on one level, and let administrators keep tax rates current | Accepted | `Commerce`, `Form` |
| [022](022-admin-workspaces-over-records.md) | Build the admin around editor workspaces, not around records | Accepted | `Submission`, `Commerce`, `Mail`, `Form`, `Shared` |
| [023](023-one-package-with-catalog-and-shop.md) | Ship forms, commerce, an own PIM and a shop as switchable slices of one package, Yiggle Hive | Accepted | `Catalog`, `Shop`, `Commerce`, `Form`, `Submission`, `Shared` |
| [024](024-own-settings-screens.md) | Render the Yiggle Hive settings screens ourselves, as one document with an index | Accepted, palette superseded by 040 | `Form`, `Mail`, `Commerce`, `Webhook`, `Shared` |
| [025](025-what-a-form-costs-follows-from-its-prices.md) | Derive whether a form costs money from its prices, and ask only how visitors pay | Accepted, no invoices offline superseded by [042](042-money-received-by-hand-pays-the-order.md) | `Form`, `Commerce`, `Submission` |
| [026](026-tax-category-is-shared-rates-are-the-shops.md) | Keep the tax category with what is sold and let administrators choose which categories their shop uses | Accepted | `Shared`, `Form`, `Commerce` |
| [027](027-vat-follows-the-place-of-supply.md) | Decide whose VAT applies from what is sold, not only from where the customer lives | Accepted, points 1 and 5 superseded by [041](041-tax-facts-belong-to-seller-and-product.md) | `Shared`, `Commerce`, `Form` |
| [028](028-vat-where-the-seller-is-registered-outside-the-eu.md) | Charge VAT outside the EU only where the seller says they are registered, for digital services | Accepted | `Shared`, `Commerce` |
| [029](029-tax-regimes-around-a-neutral-core.md) | Model tax as regimes around a neutral core, with EU VAT as one regime | Proposed | `Shared`, `Commerce`, `Form`, `Mail`, `Webhook` |
| [030](030-target-architecture-before-1-0.md) | Settle the target architecture before 1.0, and land every host-visible break in 0.6 | Accepted | all |
| [031](031-contexts-after-the-commerce-split.md) | Split Commerce into Pricing, Discount, Tax, Payment and Ordering, and merge Mail and Webhook into Notification | Accepted | `Pricing`, `Discount`, `Tax`, `Payment`, `Ordering`, `Notification`, `Shared` |
| [032](032-names-in-the-domain-language.md) | Name types, Twig functions and makers in the domain language | Accepted, point 4 superseded by [039](039-no-old-names-in-0-6.md) | all |
| [033](033-money-questions-through-a-port-and-contributors.md) | Ask money questions through one port and let the money contexts contribute | Accepted | `Form`, `Submission`, `Notification`, `Processing`, `Pricing`, `Payment`, `Ordering` |
| [034](034-field-type-parts.md) | Build a field type from parts and let Pricing price it | Accepted | `Form`, `Submission`, `Pricing`, `Payment` |
| [035](035-aggregates-guard-their-invariants.md) | Let aggregates change through intention methods that guard their invariants | Accepted | `Form`, `Submission`, `Discount`, `Payment`, `Ordering` |
| [036](036-submissions-keep-what-they-answered.md) | Let a submission keep the definition it was answered against | Accepted | `Form`, `Submission`, `Notification` |
| [037](037-definition-warnings-outside-the-aggregate.md) | Keep definition warnings outside the aggregate and price checks in Pricing | Accepted | `Form`, `Pricing`, `Payment`, `Shared` |
| [038](038-release-based-contracts.md) | Measure every contract from release to release, and stabilise one context group per release | Accepted | all |
| [039](039-no-old-names-in-0-6.md) | Leave no name of the form wizard in 0.6, also not outside PHP | Accepted | all |
| [040](040-own-admin-look.md) | Give the Yiggle Hive screens their own look inside Sulu's chrome | Accepted | `Shared`, admin screens |
| [041](041-tax-facts-belong-to-seller-and-product.md) | Keep tax facts with the seller and the product, never with the form | Accepted | `Shared`, `Payment`, `Ordering`, `Tax`, `Pricing` |
| [042](042-money-received-by-hand-pays-the-order.md) | Let an editor mark money paid in cash or by transfer as received, and invoice it like an online payment | Accepted | `Ordering`, `Payment`, `Submission` |
| [043](043-use-a-symfony-component-where-it-solves-a-generic-problem.md) | Use a Symfony component where it solves a generic problem without taking rules out of the model | Accepted | all |

## Status legend

| Status     | Meaning                                                                      |
|------------|------------------------------------------------------------------------------|
| Proposed   | Under discussion; the code may not follow it yet.                            |
| Accepted   | In force. The code follows it and its Enforcement section keeps it that way. |
| Superseded | Replaced by a later ADR, linked from the Status line. Kept for the history.  |
| Deprecated | No longer applies and has no successor (the concern itself went away).       |

An accepted ADR is not edited to change its decision. Write a new ADR that supersedes it and update the Status line of
the old one; fixing typos, links and renamed classes is fine.

## When to write an ADR

Write one when a change:

- adds, removes or merges a bounded context, or changes which context may depend on which;
- changes the public API boundary (`@api` / `@internal`) or the backward compatibility promise;
- adds an extension mechanism (attribute, tag, registry, object configuration, template block) or changes how one works;
- changes how data is persisted or migrated, or how work moves between requests (Messenger, events);
- picks one approach over a reasonable alternative that a future contributor would likely propose again.

Do not write one for a bug fix, a new field type or option that uses an existing extension point, or a refactor that
stays inside the rules of an existing ADR.

## How to write one

1. Copy [`template.md`](template.md) to `NNN-short-kebab-title.md` with the next free number.
2. Fill every section. *Enforcement* names the deptrac rule, test or PHPStan rule that fails when the decision is
   broken; "code review" is only acceptable when no tool can check it, and then say why.
3. Add a Mermaid diagram when the decision is about structure or flow (see [CONVENTIONS](../CONVENTIONS.md#diagrams)).
4. Add the ADR to the index above in the same commit as the code it describes.

## Earlier decision logs

0.5.0 starts a new log. The earlier ADRs described the layer-first layout and decisions that no longer match the code,
so they were removed instead of patched:

- ADR 001–007 as released: [tag `v0.4.2`](https://github.com/Predjee/hive-bundle/tree/v0.4.2/docs/adr).
- ADR 001–013 as last written before the reset (never released):
  [commit `e15f370`](https://github.com/Predjee/hive-bundle/tree/e15f370dfecf83cc6098a24e1531a3445730a7f9/docs/adr).

Numbers in code, docs and commit messages from before 0.5.0 refer to those logs; the numbers were reused.
