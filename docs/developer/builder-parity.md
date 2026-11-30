# Builder parity matrix

> **Who is this for:** contributors working on the visual form builder.
> **What you will know:** which capability of the block editor on the *Steps* tab the builder still has to cover, and in which ticket.

The visual builder ([ADR 014](../adr/014-visual-form-builder.md)) replaces the block editor as the default only
when every row below is **Done**. A row is done when the builder can create, edit and remove it, and an existing
form that uses it survives an unchanged open and save (the round-trip test). Tick a row in the ticket that
delivers it; never tick a row without that test.

Status values: **Open**, **Done**.

## The round-trip test

The forms in `tests/Fixtures/RoundTrip/*.json` together use every core field type, step and field conditions
(`all` and `any`), repeatable groups with row conditions, dependent options, prices, a hidden field filled from
the link, and the custom `acme_rating` type with config keys the admin does not know. Each fixture holds the admin
payload (`form`) and sample `answers`.

- `tests/Functional/Form/FormRoundTripFunctionalTest.php` creates each form, sends the admin `GET` body back
  unchanged with `PUT` and asserts that the stored definition and the `ConditionEvaluator` and `PriceCalculator`
  results for the sample answers are identical.
- `tests/js/round_trip.test.mjs` uses `assertRoundTrip(transform)` from `tests/js/support/roundTrip.mjs`. A builder
  ticket passes its value transformer (load → save) to it; it must return every fixture unchanged.

A new capability gets a case in a fixture (or a new fixture) in the ticket that delivers it. Both tests pick up
new files on their own.

## Steps

| Capability | Builder ticket | Status |
|------------|----------------|--------|
| Step list in order, select a step | FW-902 | Done |
| Add a step (new uuid, existing uuids untouched) | FW-903 | Open |
| Step title (`title`, required) | FW-903 | Open |
| Step instruction (`stepInstruction`) | FW-903 | Open |
| Reorder steps | FW-903 | Open |
| Delete a step (at least one step remains) | FW-903 | Open |
| Step conditions, *When to show this step?* (`conditions`, all/any) | FW-907 | Open |

## Fields: shared settings

| Capability | Builder ticket | Status |
|------------|----------------|--------|
| Add a field of any registered type | FW-904, FW-905 | Open |
| Reorder fields within a step and move them to another step | FW-905 | Open |
| Delete a field | FW-905 | Open |
| Label (`label`, required) | FW-906 | Open |
| Name (`name`, unique, key of stored answers) | FW-906, FW-909 | Open |
| Width (`width`: 100%, 75%, 66%, 50%, 33%, 25%) | FW-906 | Open |
| Required (`required`) | FW-906 | Open |
| Include in mail to us (`includeInAdminMail`) | FW-906 | Open |
| Include in mail to the customer (`includeInCustomerMail`) | FW-906 | Open |
| Field conditions, *When to show this field?* (`conditions`, all/any) | FW-907 | Open |
| Readable summary of a condition, warning on rules pointing to deleted fields or options | FW-907 | Open |
| Prefill parameter (`prefillParam`) and *locked for the visitor* (`prefillLocked`) on prefillable types | FW-906 | Open |
| VAT rate (`vatRate`) and *prices exclude VAT* (`pricesExcludeVat`) on price types, only with commerce on | FW-906 | Open |
| Price inputs (`price`, `receiptLabel`) hidden when commerce is off | FW-904, FW-906 | Open |

## Fields: core field types

| Field type | Type-specific properties | Builder ticket | Status |
|------------|--------------------------|----------------|--------|
| Text (`text`) | shared settings only | FW-906 | Open |
| Email (`email`) | shared settings only | FW-906 | Open |
| Phone (`tel`) | shared settings only | FW-906 | Open |
| Text area (`textarea`) | `rows` | FW-906 | Open |
| Number (`number`) | `min`, `max`, `step` | FW-906 | Open |
| Whole number (`integer`) | `min`, `max` | FW-906 | Open |
| Date (`date`) | `min`, `max`, `minAge`, `maxAge` | FW-906 | Open |
| Checkbox (`checkbox`) | `defaultChecked` | FW-906 | Open |
| Consent (`consent`) | `linkUrl`, `linkText` | FW-906 | Open |
| Hidden value (`hidden`) | `value`, `prefillParam` (not lockable) | FW-906 | Open |
| Text / image (`content_block`) | `content`, `image`, `imageAlt`, `showLabel`; no required or mail flags | FW-906 | Open |
| File upload (`file_upload`) | `kinds`, `maxSizeMb`, `maxFiles`, `adminMail`, `help` | FW-906 | Open |
| Choice with price (`choice_with_price`) | `presentation`, `multiple`, `receiptLabel`, `options` (`label`, `value`, `price`, `capacity`) | FW-906 | Open |
| Checkbox with price (`checkbox_with_price`) | `price`, `defaultChecked`, `receiptLabel` | FW-906 | Open |
| Yes/no with price (`radio_with_price`) | `yesLabel`, `noLabel`, `receiptLabelYes`, `receiptLabelNo`, `price` | FW-906 | Open |
| Quantity with price (`quantity_with_price`) | `price`, quantity limits, `receiptLabel` | FW-906 | Open |
| Repeatable group (`wizard_repeatable_group`) | `minRows`, `maxRows`, `addLabel`, `removeLabel`, `rowFields` | FW-908 | Open |

## Repeatable groups and options

| Capability | Builder ticket | Status |
|------------|----------------|--------|
| Row fields shown inside the group; add, reorder, edit, delete them | FW-908 | Open |
| Only types allowed inside a group are offered (`isAllowedInsideRepeatableGroup()`) | FW-908 | Open |
| Row conditions (`conditions` on a row field) | FW-908 | Open |
| Minimum and maximum rows | FW-908 | Open |
| Dependent options, *Show this option if…* (`conditions` on a choice option) | FW-908 | Open |

## Extension and data safety

| Capability | Builder ticket | Status |
|------------|----------------|--------|
| Custom field type appears in the palette without implementing the presentation interface | FW-904 | Open |
| Custom field type properties from `getSuluProperties()` editable | FW-906 | Open |
| Unknown config keys on steps, fields, row fields and options survive a save | FW-901, FW-906 | Open |
| Open and save without changes leaves the stored definition identical | FW-901, FW-902 | Done |
| Existing uuids and names never change on move, rename of a label or save | FW-903, FW-905, FW-909 | Open |
| Validation errors from the server (422) shown to the editor in plain language | FW-903, FW-910 | Open |
