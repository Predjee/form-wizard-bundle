# Builder parity matrix

> **Who is this for:** contributors working on the visual form builder.
> **What you will know:** which capabilities of the *Steps & fields* tab the builder covers and how each is tested.

The visual builder ([ADR 014](../adr/014-visual-form-builder.md)) replaced the block editor once every row below was
**Done**. A row is done when the builder can create, edit and remove it, and an existing
form that uses it survives an unchanged open and save (the round-trip test). Mark a row done in the change that
delivers it; never without that test.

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
  change passes its value transformer (load → save) to it; it must return every fixture unchanged.

A new capability gets a case in a fixture (or a new fixture) in the change that delivers it. Both tests pick up
new files on their own.

`large-form.json` holds 20 steps of 30 fields, conditions on half of them and two repeatable groups.
`tests/js/builder_performance.test.mjs` uses it to check that opening, selecting and reordering stays within a
generous time bound, and that the builder's one-pass condition statuses (`walkConditionOwners`) equal the earlier
sources computed per location. The builder computes its condition statuses, problems and field type catalog once
per change of the `steps` value, not on every render; keep new derived data in the same memoized `analysis`.

## Steps

| Capability | Status |
|------------|--------|
| Step list in order, select a step | Done |
| Add a step (new uuid, existing uuids untouched) | Done |
| Step title (`title`, required) | Done |
| Step instruction (`stepInstruction`) | Done |
| Reorder steps | Done |
| Delete a step (at least one step remains) | Done |
| Step conditions, *When to show this step?* (`conditions`, all/any) | Done |
| Keyboard-only use: focus kept after add, move, duplicate and delete; changes announced to screen readers | Done |

## Fields: shared settings

| Capability | Status |
|------------|--------|
| Add a field of any registered type | Done |
| Reorder fields within a step and move them to another step | Done |
| Delete a field | Done |
| Label (`label`, required) | Done |
| Name (`name`, unique, key of stored answers) | Done |
| Width (`width`: 100%, 75%, 66%, 50%, 33%, 25%) | Done |
| Required (`required`) | Done |
| Used for (`role`: `first_name`, `last_name`; with payments also `billing_country`, `company_name`, `vat_number`; one field per role, top-level fields only) | Done |
| Include in mail to us (`includeInAdminMail`) | Done |
| Include in mail to the customer (`includeInCustomerMail`) | Done |
| Field conditions, *When to show this field?* (`conditions`, all/any) | Done |
| Readable summary of a condition, warning on rules pointing to deleted fields or options | Done |
| Prefill parameter (`prefillParam`) and *locked for the visitor* (`prefillLocked`) on prefillable types | Done |
| VAT category (`taxCategory`: `standard`, `reduced`, `reduced_2`, `zero`, `exempt`, labelled with the seller's current rate) and *prices exclude VAT* (`pricesExcludeTax`) on price types, only with commerce on | Done |
| Price inputs (settings marked with the price part) hidden when commerce is off | Done |
| Field types with price settings left out of the palette when commerce is off; offered on every form when it is on | Done |

## Fields: core field types

| Field type | Type-specific properties | Status |
|------------|--------------------------|--------|
| Text (`text`) | shared settings only | Done |
| Email (`email`) | shared settings only | Done |
| Phone (`tel`) | shared settings only | Done |
| Country (`country`) | `help`, `role` (`billing_country`); options come with the type | Done |
| Text area (`textarea`) | `rows` | Done |
| Number (`number`) | `min`, `max`, `step` | Done |
| Whole number (`integer`) | `min`, `max` | Done |
| Date (`date`) | `min`, `max`, `minAge`, `maxAge` | Done |
| Checkbox (`checkbox`) | `defaultChecked` | Done |
| Consent (`consent`) | `linkUrl`, `linkText` | Done |
| Hidden value (`hidden`) | `value`, `prefillParam` (not lockable) | Done |
| Text / image (`content_block`) | `content`, `image`, `imageAlt`, `showLabel`; no required or mail flags | Done |
| File upload (`file_upload`) | `kinds`, `maxSizeMb`, `maxFiles`, `adminMail`, `help` | Done |
| Choice with price (`choice_with_price`) | `presentation`, `multiple`, `receiptLabel`, `options` (`label`, `value`, `price`, `capacity`) | Done |
| Choice with price from an option source | `optionSource`; options read-only, never stored | Done |
| Checkbox with price (`checkbox_with_price`) | `price`, `defaultChecked`, `receiptLabel` | Done |
| Yes/no with price (`radio_with_price`) | `yesLabel`, `noLabel`, `receiptLabelYes`, `receiptLabelNo`, `price` | Done |
| Quantity with price (`quantity_with_price`) | `price`, quantity limits, `receiptLabel` | Done |
| Repeatable group (`repeatable_group`) | `minRows`, `maxRows`, `addLabel`, `removeLabel`, `rowFields` | Done |

## Repeatable groups and options

| Capability | Status |
|------------|--------|
| Row fields shown inside the group; add, reorder, edit, delete them | Done |
| Only types allowed inside a group are offered (`isAllowedInsideRepeatableGroup()`) | Done |
| Row conditions (`conditions` on a row field) | Done |
| Minimum and maximum rows | Done |
| Dependent options, *Show this option if…* (`conditions` on a choice option) | Done |

## Extension and data safety

| Capability | Status |
|------------|--------|
| Custom field type appears in the palette without implementing the presentation interface | Done |
| Custom field type properties from `getSuluProperties()` editable | Done |
| Unknown config keys on steps, fields, row fields and options survive a save | Done |
| Open and save without changes leaves the stored definition identical | Done |
| Existing uuids and names never change on move, rename of a label or save | Done |
| Validation errors from the server (422) shown to the editor in plain language | Done |
