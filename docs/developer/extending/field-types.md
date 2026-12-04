# Field types

> **Who is this for:** developers adding an input type editors can pick in the form builder.
> **What you will know:** how to write, register, translate and test a field type handler.

A field type is a handler service with a key. The handler tells the bundle which Symfony form type renders the
field, which settings editors fill in, and which constraints validate the answer.

| `@api` type | Role |
|-------------|------|
| `Form\Domain\FieldType\AsWizardFieldType` | Attribute that registers the handler under its key (tag `AsWizardFieldType::TAG`). |
| `Form\Domain\FieldType\WizardFieldTypeHandlerInterface` | The contract every handler implements. |
| `Form\Domain\FieldType\AbstractWizardFieldTypeHandler` | Base class with defaults for operators, `required` and repeatable groups. |
| `Form\Domain\Condition\ConditionOperator` | The operators conditions on this field may use. |

## 1. Generate the handler

With `symfony/maker-bundle` installed:

```bash
bin/console make:wizard-field-type
```

It asks for a class name and a key, and writes the handler and a unit test. Or write it by hand as below.

## 2. Write the handler

A star rating from 1 to a maximum the editor sets:

```php
// src/FormWizard/RatingFieldTypeHandler.php
<?php

declare(strict_types=1);

namespace App\FormWizard;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AsWizardFieldType;

#[AsWizardFieldType(self::KEY)]
final class RatingFieldTypeHandler extends AbstractWizardFieldTypeHandler
{
    public const string KEY = 'rating';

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
                'meta' => ['title' => 'app.form_wizard.rating.max'],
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
- `AbstractWizardFieldTypeHandler::getConstraints()` adds `NotBlank` for required fields. Override `maxLength()` for
  free text, so answers stay bounded.

Autoconfiguration registers the class: with the default `config/services.yaml`, nothing else is needed.

## 3. Name it in the admin

The field type picker reads `yiggle_form_wizard.form.field.type.<key>` from the `admin` domain. Setting titles
use the keys you return in `meta.title`.

```yaml
# translations/admin.en.yaml
yiggle_form_wizard:
    form:
        field:
            type:
                rating: 'Rating'
app:
    form_wizard:
        rating:
            max: 'Highest rating'
```

Clear the admin cache (`bin/adminconsole cache:clear`) and check the registration:

```bash
bin/console debug:form-wizard
```

## Optional capabilities

Implement these interfaces next to the handler when the field needs them. All live in `Form\Domain\FieldType`.

| Interface | Implement it when |
|-----------|-------------------|
| `PrefillableFieldTypeInterface` | A page link may fill in the answer (`prefillValue()`). The link is untrusted: return only values the field itself could produce, else `null`. |
| `FixedValueFieldTypeInterface` | The server always sets the value (`fixedValue()`); a posted value is ignored. |
| `DisplayOnlyFieldTypeInterface` | The field only shows something and leaves no data in submissions, mails or exports. |
| `ReceiptAwareFieldTypeHandlerInterface` | The answer appears on the receipt (`getReceiptDescription()`). |
| `PriceAwareFieldTypeHandlerInterface` | The answer adds a price in cents (`calculatePriceInCents()`). Commerce only; without Commerce prices are zero. |
| `ItemizedPriceFieldTypeHandlerInterface` | The answer consists of items with a quantity, a unit price and a chosen option (`priceItems()` returns `PriceItem`s). Each item becomes its own receipt and order line. Build the items from the field's settings only, so a posted value the settings do not offer yields nothing. Without it, a priced answer is one line. |
| `ReceiptTriggeringFieldTypeHandlerInterface` | Changing the answer refreshes the receipt in the browser. |
| `FieldTypePresentationInterface` | You want to choose the icon and group of the field type in the visual form builder palette. |

`isAllowedInsideRepeatableGroup()` (from `AdminComplexityAwareInterface`) returns `true` in the base class;
return `false` when the field cannot repeat, such as a file upload.

### Palette icon and group

The visual form builder (`yiggle_form_wizard.admin.form_editor: builder`) lists field types by their translated
name in groups. Without `FieldTypePresentationInterface` a field type appears under *Advanced* with a pen icon, so
nothing is required. To place it elsewhere:

```php
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;

final class RatingFieldTypeHandler extends AbstractWizardFieldTypeHandler implements FieldTypePresentationInterface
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

### Settings panel

The builder's settings panel renders the same properties as the block editor, from `getSuluProperties()`, with
Sulu's own form fields: no JavaScript is needed. The properties are grouped as *General* (label, required,
width), *Options* (every property of your type, plus VAT and price), *Mail* and *Advanced* (name, prefill). Keys
in a field's configuration that your properties do not declare are saved back unchanged.

## Rendering

The field renders through the bundle's form theme. To change its markup, add a block for its Symfony form type
in an overridden `submission/form/wizard_theme.html.twig`, see [Templates and styling](templates.md). Keep the
`yw-field` row and the `.yw-errors` container, which the browser validation needs.

Tests: [Testing your extension](../testing.md#field-types).
