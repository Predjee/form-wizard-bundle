# Getting started: your first extension

> **Who is this for:** a Symfony developer who wants to add something to Yiggle Hive for the first time.
> **What you will know:** how an extension is made, registered, named, tried and tested, in about fifteen minutes.

You extend Yiggle Hive from your own project, never by changing the bundle. Every extension follows the same three
rules:

1. **Build on `@api` types only.** They keep their signature within a minor version; anything `@internal` may change
   in any release.
2. **Register with an attribute or an interface.** `#[AsFieldType]`, `#[AsPaymentProvider]`, … or an autoconfigured
   interface; no service configuration needed.
3. **Name everything in both languages.** Editors see English or Dutch, so every label goes into
   `translations/admin.en.yaml` and `admin.nl.yaml`.

This page builds one extension end to end: a star rating editors can add to a form. The other extension points work
the same way; [Where next](#where-next) points to them.

## 1. Generate it

With `symfony/maker-bundle` installed (as a dev dependency):

```bash
bin/console make:hive-field-type Rating
```

This writes `src/HiveForm/FieldType/RatingFieldTypeHandler.php` (a text field to start from) and a unit test in
`tests/HiveForm/FieldType/`, and adds the type's name to `translations/admin.*.yaml` (or prints the lines to add when
the file exists). The attribute `#[AsFieldType]` registers it; there is nothing else to wire.

## 2. Make it a rating

Replace the generated class with a rating from 1 to a maximum the editor picks. Extending
`AbstractFieldTypeHandler` gives sensible defaults, so you only write what differs:

```php
// src/HiveForm/FieldType/RatingFieldTypeHandler.php
namespace App\HiveForm\FieldType;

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

    // The website: a row of choices from 1 to the maximum.
    public function getSymfonyType(): string
    {
        return ChoiceType::class;
    }

    public function buildSymfonyOptions(array $config): array
    {
        $range = range(1, $this->max($config));

        return ['expanded' => true, 'choices' => array_combine(array_map('strval', $range), $range)];
    }

    // The builder: one setting, and a place in the palette.
    public function getSuluProperties(): array
    {
        return [['name' => 'max', 'type' => 'number', 'meta' => ['title' => 'app.hive.rating.max'], 'colspan' => 6]];
    }

    public function getAdminIcon(): string
    {
        return 'su-list-ol';
    }

    public function getAdminCategory(): string
    {
        return self::CATEGORY_CHOICE;
    }

    // Conditions and the export filter: a rating compares as a choice, also "more than" and "less than".
    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::Options;
    }

    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::GreaterThan, ConditionOperator::LessThan];
    }

    /** @param array<string, mixed> $config */
    private function max(array $config): int
    {
        $max = $config['max'] ?? 5;

        return \is_numeric($max) ? max(2, min(10, (int) $max)) : 5;
    }
}
```

A required rating is checked on the server by the base class; you never rely on the browser alone.

## 3. Name it

The maker added the type's name. Add the setting's label next to it, in both files:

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

```yaml
# translations/admin.nl.yaml
yiggle_hive:
    form:
        field:
            type:
                rating: 'Beoordeling'
app:
    hive:
        rating:
            max: 'Hoogste waardering'
```

## 4. Try it

```bash
bin/adminconsole cache:clear
bin/console debug:hive          # lists "rating" among the field types
```

Open a form's *Steps & fields* tab: *Add field* shows *Rating* under *Choices*. Add it, set the highest rating, set
the form *Online* and fill it in on the website. The answer shows in the inbox, the export and the mails like any
other, and a later field can be shown only when the rating is more than 3.

## 5. Test it

The generated test was written for the text field you replaced: keep its key and required cases, and test the
rating's own rules instead of the placeholder:

```php
public function testOffersOneChoicePerStarUpToTheMaximum(): void
{
    $options = (new RatingFieldTypeHandler())->buildSymfonyOptions(['max' => 3]);

    self::assertSame(['1' => 1, '2' => 2, '3' => 3], $options['choices']);
}

public function testKeepsTheMaximumBetweenTwoAndTen(): void
{
    self::assertCount(10, (new RatingFieldTypeHandler())->buildSymfonyOptions(['max' => 50])['choices']);
}
```

```bash
vendor/bin/phpunit tests/HiveForm/FieldType
```

[Testing your extension](testing.md) shows how to test listeners, payment providers and the wiring.

## Where next

| You want to | Read |
|-------------|------|
| Give the rating a price | [Field types: a price](extending/field-types.md#a-price) |
| Change how a form looks | [Templates and styling](extending/templates.md) |
| Store your own data on a form, with a setting in the admin | [Own data](extending/own-data.md) |
| Do something when a submission is completed | [Events](extending/events.md) |
| Send answers to another system | [Webhook keys and export columns](extending/webhook-and-export-data.md) |
| Hold a submission until someone approves it | [Completion gates](extending/completion-gates.md) |
| Take payments through another provider | [Payment providers](extending/payment-providers.md) (preview) |
| See every extension point | [Extending](extending/README.md) |
