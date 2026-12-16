# Field types

> **Who is this for:** developers adding an input type editors can pick in the form builder.
> **What you will know:** how to write, register, translate and test a field type handler.

A field type is a handler service with a key. The handler is made of three parts: its definition (the rules its
answers follow), its website field (the Symfony form type that renders it) and its admin form (the settings editors
fill in and its place in the builder's palette). A price is an optional part of its own, see
[A price](#a-price).

| `@api` type | Role |
|-------------|------|
| `Form\Domain\FieldType\AsFieldType` | Attribute that registers the handler, or another part, under its key. |
| `Form\Domain\FieldType\FieldTypeHandlerInterface` | The contract every handler implements: the definition and admin parts below. |
| `Form\Domain\FieldType\FieldTypeDefinitionInterface` | Condition operators, constraints, use inside a repeating group, whether it takes answers, what kind of value it holds. |
| `Form\Domain\FieldType\FieldValueKind` | What a condition or export filter compares the answer with: text, number, date, options or yes/no. |
| `Submission\UserInterface\FieldType\WebsiteFieldTypeInterface` | Every handler implements it too: the Symfony form type and its options. A handler without it fails the container build. |
| `Form\Domain\FieldType\AdminFieldTypeInterface` | The settings properties, the palette icon and category. |
| `Form\Domain\FieldType\AbstractFieldTypeHandler` | Base class with the defaults of the definition and admin parts. |
| `Form\Domain\Condition\ConditionOperator` | The operators conditions on this field may use. |
| `Pricing\Domain\FieldType\FieldPriceInterface` | Optional: what an answer costs. |

## 1. Generate the handler

With `symfony/maker-bundle` installed:

```bash
bin/console make:hive-field-type
```

It asks for a class name and a key, and writes the handler and a unit test. Or write it by hand as below.

## 2. Write the handler

A star rating from 1 to a maximum the editor sets:

```php
// src/HiveForm/RatingFieldTypeHandler.php
<?php

declare(strict_types=1);

namespace App\HiveForm;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

#[AsFieldType(self::KEY)]
final class RatingFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface
{
    public const string KEY = 'rating';

    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::Options;
    }

    public function getSymfonyType(): string
    {
        return ChoiceType::class;
    }

    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'max',
                'type' => 'number',
                'meta' => ['title' => 'app.hive.rating.max'],
                'colspan' => 6,
            ],
        ];
    }

    public function buildSymfonyOptions(array $config): array
    {
        $range = range(1, $this->max($config));

        return [
            'expanded' => true,
            'choices' => array_combine(array_map('strval', $range), $range),
        ];
    }

    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::GreaterThan, ConditionOperator::LessThan];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function max(array $config): int
    {
        $max = $config['max'] ?? 5;

        return \is_numeric($max) ? max(2, min(10, (int) $max)) : 5;
    }
}
```

- The **key** is stored with every answer. Never change it once forms use it. Two handlers with the same key fail
  the container build.
- `getSuluProperties()` returns Sulu form properties. Their values arrive as `$config` in `buildSymfonyOptions()`
  and `getConstraints()`, next to the bundle's own settings such as `label`. Treat `$config` as untrusted
  input: it is whatever the editor saved.
- The bundle sets `label`, `required`, `constraints` and the row width after calling `buildSymfonyOptions()`;
  return only the options of your form type. `getConstraints()` receives `required` in `$config`.
- `AbstractFieldTypeHandler::getConstraints()` adds `NotBlank` for required fields. Override `maxLength()` for
  free text, so answers stay bounded.

Autoconfiguration registers the class: with the default `config/services.yaml`, nothing else is needed.

## 3. Name it in the admin

The field type picker reads `yiggle_hive.form.field.type.<key>` from the `admin` domain. Setting titles
use the keys you return in `meta.title`.

```yaml
# translations/admin.en.yaml
yiggle_hive:
    form:
        field:
            type:
                rating: 'Rating'
app:
    hive:
        rating:
            max: 'Highest rating'
```

Clear the admin cache (`bin/adminconsole cache:clear`) and check the registration:

```bash
bin/console debug:hive
```

## Optional capabilities

Implement these interfaces next to the handler when the field needs them. All live in `Form\Domain\FieldType`. The
bundle never asks which type a field is, only which of these it implements, so your type takes part in everything a
bundle type does.

| Interface | Implement it when |
|-----------|-------------------|
| `PrefillableFieldTypeInterface` | A page link may fill in the answer (`prefillValue()`). The link is untrusted: return only values the field itself could produce, else `null`. |
| `FixedValueFieldTypeInterface` | The server always sets the value (`fixedValue()`); a posted value is ignored, and a page link cannot lock it. |
| `FixedOptionsFieldTypeInterface` | The field brings its own options, such as countries (`getFixedOptionValues()`, `getFixedOptionLabel()`); conditions and export filters offer them. |
| `AnswerDisplayInterface` | The stored answer reads differently for people (`displayValue()`), such as a code shown as its name; the inbox, export, mails and webhook display values use it. |
| `EmailAnswerInterface` | The answer is an e-mail address, so the confirmation can go to it. |
| `FileAnswerInterface` | The answer is a list of uploaded files (`adminMail()` says whether the organisation's mail links or attaches them). |
| `OptionSourceFieldTypeInterface` | The `options` may come from an [option source](option-sources.md) instead of the editor. |
| `RowContainerFieldTypeInterface` | The field repeats the fields in its `rowFields`, like the repeatable group: it needs at least one, and mails offer a repeat block. |

Override these defaults of `AbstractFieldTypeHandler` where they do not fit:

- `takesAnswers()` returns `true`; return `false` when the field only shows something, such as text or an image,
  and leaves no data in submissions, mails, webhooks or exports.
- `isAllowedInsideRepeatableGroup()` returns `true`; return `false` when the field cannot repeat, such as a file
  upload.
- `getFieldRoles()` returns `[]`; return the `FieldRole`s a field of this type may hold, such as
  `FieldRole::BillingCountry` for a country picker. A role on another type is refused when the form is saved.
- `getValueKind()` returns `FieldValueKind::Text`; return `Number`, `Date`, `Options` or `YesNo` so conditions and
  export filters offer a number, a date picker or the field's options instead of a text input.

### Palette icon and group

The visual form builder lists field types by their translated
name in groups. By default a field type appears under *Advanced* with a pen icon. To place it elsewhere:

```php
final class RatingFieldTypeHandler extends AbstractFieldTypeHandler
{
    public function getAdminIcon(): string
    {
        return 'su-heart'; // any Sulu admin icon
    }

    public function getAdminCategory(): string
    {
        return self::CATEGORY_CHOICE; // basic, choice, price, content or advanced
    }
}
```

An empty icon falls back to the pen icon and an unknown category to *Advanced*.

### A price

With payments switched on, a field type can cost money. Implement `Pricing\Domain\FieldType\FieldPriceInterface`
in the handler or in a class of its own, registered with `#[AsFieldType]` under the same key. Without payments the
field is an ordinary input that costs nothing.

- `priceItems()` returns the `PriceItem`s of an answer: a quantity, a unit price in minor units of the form's
  currency and the chosen option. A price typed in the settings is a decimal; `$currency->toMinor()` turns it into
  minor units (1250 for € 12,50, 1500 for ¥1,500, 1250 for KWD 1.250).
  Each item becomes its own receipt and order line. Build the items from the field's settings only, so a posted
  value the settings do not offer yields nothing.
- `receiptDescription()` is the text under the field's label on the receipt.
- `triggersReceiptUpdate()` returns `true` when a change of the answer can change the price, so the receipt in the
  browser refreshes.
- A setting only the price needs, such as a price or a receipt label, carries
  `AdminFieldTypeInterface::PART => CoreFieldType::PRICE_PART` in `getSuluProperties()`, also inside a block. The
  settings screen shows it only where a price part is registered for the key, so without payments it stays out.
  A field type with such a setting is left out of the builder's palette while the installation offers no prices; a
  field of that type already on a form stays.
- An amount of money uses the property type `AdminFieldTypeInterface::MONEY_TYPE` instead of `number`: the builder
  shows it with the form's currency and stores the decimal the editor typed, which `Currency::toMinor()` reads.

```php
// src/HiveForm/RatingPrice.php
#[AsFieldType(RatingFieldTypeHandler::KEY)]
final readonly class RatingPrice implements FieldPriceInterface
{
    public function priceItems(array $config, mixed $value, Currency $currency): array
    {
        return is_numeric($value) ? [new PriceItem((int) $value, $currency->toMinor('2.50'))] : [];
    }

    public function receiptDescription(array $config, mixed $value, Currency $currency): ?string
    {
        return is_numeric($value) ? $value . ' stars' : null;
    }

    public function triggersReceiptUpdate(array $config): bool
    {
        return true;
    }
}
```

### Settings panel

The builder's settings panel renders the properties from `getSuluProperties()`, with
Sulu's own form fields: no JavaScript is needed. A `checkbox` property shows as a switch. The properties are grouped as
*General* (label, required, width), *Options* (every property of your type, plus VAT when the type has a price), *Mail*
and *Advanced* (name, prefill). Keys
in a field's configuration that your properties do not declare are saved back unchanged.

## Rendering

The field renders through the bundle's form theme. To change its markup, add a block for its Symfony form type
in an overridden `submission/form/form_theme.html.twig`, see [Templates and styling](templates.md). Keep the
`hive-field` row and the `.hive-errors` container, which the browser validation needs.

Tests: [Testing your extension](../testing.md#field-types).
