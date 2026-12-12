# Extending the bundle

> **Who is this for:** developers adding behaviour without modifying the bundle.
> **What you will know:** which extension points exist, which `@api` types each uses and how it is registered.

New here? [Getting started](../getting-started.md) builds one extension end to end.

You extend the bundle in five ways only: attributes for plug-ins with a key, autoconfigured interfaces, service
aliases, entities of your own for own data, and template overrides ([ADR 008](../../adr/008-extension-model.md)).
Every type on these pages is `@api` and keeps its signature within a minor version
([ADR 005](../../adr/005-public-api-boundary.md)). Interfaces you implement, such as field types and form
kinds, get no new methods outside a major release unless the matching `Abstract*` class supplies them. Interfaces
marked `@use-only`, such as the form and submission models and repositories, are for injecting and calling: extend the
`Base*` classes instead of implementing them, because a minor release may add methods. Anything else, such as decorating an `@internal` service or
extending a class that is not `Base*` or `Abstract*`, is unsupported and may break in any release.

| You want to | Page | Registered by |
|-------------|------|---------------|
| Add an input type editors can pick | [Field types](field-types.md) | `#[AsFieldType('key')]` |
| Add a kind of form with its own field types, steps and admin list | [Form kinds](form-kinds.md) | `#[AsFormKind('key')]` |
| Fill a choice field's options and prices from a catalogue | [Option sources](option-sources.md) | `#[AsOptionSource('key')]` |
| Store and edit own data on forms or submissions | [Own data](own-data.md) | Own entity, autoconfigured interfaces |
| React to a submission or payment | [Events](events.md) | `#[AsEventListener]` |
| Hold a submission until an approval or check | [Completion gates](completion-gates.md) | Service alias |
| Count stock kept elsewhere, with places held while a payment is open | [Availability and reservations](availability.md) | Autoconfigured interface |
| Send mails for own lifecycle states, or own mail designs | [Mails](mails.md) | Autoconfigured interface, `mail.templates` |
| Include own data in privacy exports | [Personal data](personal-data.md) | Autoconfigured interface |
| Send own data to webhook receivers or the export | [Webhook keys and export columns](webhook-and-export-data.md) | Autoconfigured interface |
| Use another captcha than Turnstile | [Captcha](captcha.md) | Service alias |
| Change markup and styling | [Templates and styling](templates.md) | `theme.*`, template overrides |
| Add or replace browser behaviour | [Stimulus controllers](stimulus.md) | `assets/controllers.json`, `hive_form_attributes()` |

To read forms and submissions from your own code, inject `FormProviderInterface`; see [Reference](../reference.md#services).

## Preview: money for forms

These extension points belong to the money contexts (`Pricing`, `Discount`, `Tax`, `Payment`, `Ordering`). Their
`@api` types are also `@experimental` until 0.7: they may change in any release, listed in UPGRADE.md
([ADR 038](../../adr/038-release-based-contracts.md)).

| You want to | Page | Registered by |
|-------------|------|---------------|
| Add lines from a cart to the order of a form kind | [Order line sources](order-line-sources.md) | `#[AsOrderLineSource('key', kind: 'kind')]` |
| Take payments through another provider | [Payment providers](payment-providers.md) | `#[AsPaymentProvider('alias')]` |
| Change how tax is decided, or sell from another country | [Tax rates and decisions](tax.md), [Writing a tax regime](tax-regime.md) | `#[AsTaxRegime('alias')]` |

## Not an extension point

Some things look like they should be pluggable but are fixed on purpose. Use the alternative instead.

| Wanted | Why it is fixed | Do this instead |
|--------|-----------------|-----------------|
| A new condition operator | The PHP evaluator and its JavaScript mirror must agree exactly ([ADR 011](../../adr/011-one-condition-evaluator.md)). | Choose which operators your field type offers with `getSupportedConditionOperators()`, from `ConditionOperator`. |
| A new mail variable | Variables come from the form's fields, so editors see them in the mail tab. | Add a field (a `hidden` field for fixed values), or add the value in your own mail template. |

When you need a hook that is not on this page, open an issue: adding one is a minor release with a new `@api` type.
