# Option sources

> **Who is this for:** developers who keep choices and prices outside the form, such as a shop catalogue.
> **What you will know:** how to offer those choices in a form, what the bundle checks and what editors see.

An option source gives a *Choice with price* field its options: value, label, unit price, tax category and the item
a choice reserves. Editors pick the source under *Options from* in the field's settings; the options then show the
source's list and cannot be changed in the form. The bundle never stores them, so the source stays the only place they
change. Conditions, the export, mails and the order summary see them like options an editor entered.

| `@api` type | Role |
|-------------|------|
| `Form\Application\OptionSource\OptionSourceInterface` | Implement it for your source. |
| `Form\Application\OptionSource\AsOptionSource` | Registers the class under a key: `#[AsOptionSource('workshops')]`. |
| `Form\Application\OptionSource\SourceOption` | One option: value, label, unit price in minor units, tax category, item reference, supply kind. |
| `Shared\Domain\Tax\TaxCategory` | The option's VAT category; `null` uses the field's VAT setting. |
| `Shared\Domain\Tax\SupplyKind` | What the option sells, which decides whose VAT applies abroad ([tax](tax.md)); `null` uses the field's, else admission. |

`bin/console make:hive-option-source` writes a skeleton.

```php
use Yiggle\Hive\Form\Application\OptionSource\AsOptionSource;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceInterface;
use Yiggle\Hive\Form\Application\OptionSource\SourceOption;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

#[AsOptionSource('workshops')]
final class WorkshopOptionSource implements OptionSourceInterface
{
    public function __construct(
        private readonly WorkshopCatalogue $catalogue,
    ) {
    }

    public function label(): string
    {
        return 'app.option_source.workshops';
    }

    public function options(): array
    {
        $options = [];
        foreach ($this->catalogue->upcoming() as $workshop) {
            $options[] = new SourceOption(
                value: $workshop->sku,
                label: $workshop->title,
                unitMinor: $workshop->priceMinor,
                taxCategory: TaxCategory::Reduced,
                itemReference: 'workshop:' . $workshop->sku,
            );
        }

        return $options;
    }
}
```

The class is autoconfigured. Two sources with the same key fail the container build. Put the label translation in the
`admin` domain, in every admin language you support. The *Options from* setting only appears once a source is
registered.

## What the bundle enforces

- **Checked options.** `SourceOption` refuses a negative price and an empty value, label or item reference, or one
  longer than 255 bytes or with control characters. A source that throws, returns anything but `SourceOption`s or
  offers a value twice offers nothing, and the bundle logs an error; the form then has no options to choose from.
- **Server-side prices.** The price, tax category and item come from the source when the answer is priced, never from
  the browser. An answer the source does not offer is refused.
- **Text only.** Labels are always shown as text: HTML in a label is escaped on the website, in mails and on invoices.
- **Never stored.** Saving a field with a source drops any options sent along; the field keeps the source key only.
- **Validity.** A field whose source is no longer registered offers no options, and the form overview warns about it.

## Prices, VAT and availability

- `unitMinor` is in the currency of the form that uses the source; a form in another currency charges the same number.
- The option's tax category comes before the field's *Tax rate* (`taxCategory`). Whether the price includes tax follows
  the field's *Prices are entered excluding tax* setting (`pricesExcludeTax`).
- A chosen option with an item reference reserves one unit of it, through the `AvailabilityInterface` that supports
  the reference (see [Availability and reservations](availability.md)). Without such an availability nothing is held.
  Use your own prefix: references starting with `form:` belong to the bundle.

## Rules for your implementation

- Values are stored with every submission and used in conditions: never change the value of an option once
  submissions or rules use it. Use a stable id such as a SKU.
- `options()` is called at most once per request (and again after a Messenger worker resets services). Keep it fast
  and free of side effects; cache a remote catalogue yourself.
- The key is stored in the field's settings. Use lowercase letters, digits and `_`, and do not rename it.
