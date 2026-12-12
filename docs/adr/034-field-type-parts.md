# ADR 034: Build a field type from parts and let Pricing price it

## Status

Accepted (2026-12-10). Carries out point 4 of [ADR 030](030-target-architecture-before-1-0.md) as its step 5.
Amended (2026-12-11): the website part is `Submission\UserInterface\FieldType\WebsiteFieldTypeInterface`, a part of its
own like the price part, because a Symfony form type is no domain concept; what a condition compares comes from
`FieldTypeDefinitionInterface::getValueKind()`.

## Context

A field type was one handler class behind `FieldTypeHandlerInterface` that opted into behaviour through marker
interfaces: `DisplayOnlyFieldTypeInterface`, `FieldTypePresentationInterface`, `AdminComplexityAwareInterface`,
`PriceAwareFieldTypeHandlerInterface`, `ItemizedPriceFieldTypeHandlerInterface`,
`ReceiptAwareFieldTypeHandlerInterface` and `ReceiptTriggeringFieldTypeHandlerInterface`. Consumers asked
`instanceof` on the handler. The four price field types computed their prices in the core, next to plain inputs, so
the core held pricing rules, and the core checked `instanceof PriceAwareFieldTypeHandlerInterface` to decide whether a
form costs money.

## Decision

1. **Three core parts, one class.** A field type implements `FieldTypeHandlerInterface`, which is the sum of three
   `@api` parts in `Form\Domain\FieldType`. Consumers depend on the part they use.

   | Part | Methods |
   |------|---------|
   | `FieldTypeDefinitionInterface` | `getSupportedConditionOperators()`, `getConstraints()`, `isAllowedInsideRepeatableGroup()`, `takesAnswers()` |
   | `WebsiteFieldTypeInterface` | `getSymfonyType()`, `buildSymfonyOptions()` |
   | `AdminFieldTypeInterface` | `getSuluProperties()`, `getAdminIcon()`, `getAdminCategory()` and the `CATEGORY_*` constants |

   `AbstractFieldTypeHandler` gives the defaults (answers taken, icon `su-pen`, category *Advanced*, allowed in a
   repeating group). `DisplayOnlyFieldTypeInterface` becomes `takesAnswers(): false`;
   `FieldTypePresentationInterface` and `AdminComplexityAwareInterface` are folded into the parts. Prefill
   (`PrefillableFieldTypeInterface`, `FixedValueFieldTypeInterface`) stays an optional capability of the class.

2. **Optional collaborators register under the same key.** `#[AsFieldType('key')]` tags a class once for every
   interface it implements that carries `#[FieldTypePart('tag')]`, with the key as attribute. The core knows only its
   own tag; a context adds a collaborator by adding an interface with that attribute.

3. **Pricing prices field types.** `Pricing\Domain\FieldType\FieldPriceInterface` (`@api`, `priceItems()`,
   `receiptDescription()`, `triggersReceiptUpdate()`) replaces the four price markers; `PriceItem` moves with it. The
   price rules of the built-in price fields move from their handlers to `CheckboxPrice`, `RadioPrice`, `ChoicePrice`
   and `QuantityPrice` in `Pricing\Application\FieldType`. Without `Pricing` a price field is an ordinary input that
   costs nothing. The quantity bounds both sides need are the value object `Form\Domain\FieldType\QuantityRange`.

4. **The core asks the calculator.** `PriceCalculatorInterface::pricesFieldType()` (core default: `false`) answers
   whether a field type carries a price, for the admin's price settings, the palette and `FormPrices`, which stays in
   the core for the money contexts that ask whether a form costs money. `FormDefinitionCheckInterface::problems()`
   loses its unused `$hasPrices` argument.
5. **Settings belong to a part by its tag.** A setting in `getSuluProperties()` that only a part needs carries
   `AdminFieldTypeInterface::PART` with the part's tag; the bundled price inputs use `CoreFieldType::PRICE_PART`,
   which `FieldPriceInterface::FIELD_PRICE_TAG` reuses. Every part is also tagged `AsFieldType::PART_TAG`, and
   `FieldTypeRegistryInterface::hasPart()` tells the settings screen whether a field type has it, so the screen
   names no setting of its own.

## Consequences

*Positive.* The core holds no price rule and no `instanceof` on optional behaviour. A host prices its own field type
with one `FieldPriceInterface` class, without touching the core part.

*Negative.* Hosts with own field types change their interfaces: presentation methods are now required (or inherited
from `AbstractFieldTypeHandler`), a display-only type returns `false` from `takesAnswers()`, and a price field
implements `FieldPriceInterface` in a class of its own or next to its handler.

## Alternatives considered

- **Every part a class of its own, also for built-in types.** Splits each built-in type into three classes that
  always change together; the parts stay separate interfaces, so a later split costs no contract change.
- **Keep price handlers whole and move them to `Pricing`.** Price fields configured earlier would vanish with
  payments switched off, while they must still render and complete at no cost.

## Affected contexts

`Form` (the parts, the registry, the admin metadata), `Submission` (the built-in handlers, the website form),
`Pricing` (price parts), `Payment` (definition check).

## Enforcement

- `tests/Unit/Shared/PublicApiTest.php`: the parts and `FieldPriceInterface` are `@api`.
- deptrac: the core does not use `Pricing` (`deptrac.php`).
- `tests/Integration/Form/FieldTypePartsTest.php`: every registered field type has a price part exactly for the
  built-in price fields, and the core handlers implement no price interface.
