# Order line sources

> **Who is this for:** developers who add lines to an order from outside the form, such as a shop's cart.
> **What you will know:** how to add those lines, what the bundle checks and how they are stored and reserved.

An order line source adds lines to the order of every form of one [form kind](form-kinds.md): label, quantity, unit
price, tax category, an optional description and the item a line reserves. The bundle prices the lines itself, adds
them after the form's own lines and before a discount, and stores them on the order like any other line. The order
summary, mails, invoices, refunds, the export and webhooks see them as normal order lines.

| `@api` type | Role |
|-------------|------|
| `Commerce\Application\OrderLine\OrderLineSourceInterface` | Implement it for your source. |
| `Commerce\Application\OrderLine\AsOrderLineSource` | Registers the class under a key for one kind: `#[AsOrderLineSource('cart', kind: 'checkout')]`. |
| `Commerce\Application\OrderLine\SourceLine` | One line: label, quantity, unit price in cents, tax category, item reference, description, currency, supply kind. |
| `Form\Domain\Model\WizardFormInterface` | The form the order is for. |
| `Shared\Domain\Tax\TaxCategory` | The line's VAT category; `null` means the line carries no VAT. |
| `Shared\Domain\Tax\SupplyKind` | What the line sells, which decides whose VAT applies abroad ([tax](tax.md)): a shipped product is `GoodsSent`, a download `Digital`; `null` uses the form's. |

`bin/console make:wizard-order-line-source` writes a skeleton.

```php
use Yiggle\Hive\Commerce\Application\OrderLine\AsOrderLineSource;
use Yiggle\Hive\Commerce\Application\OrderLine\OrderLineSourceInterface;
use Yiggle\Hive\Commerce\Application\OrderLine\SourceLine;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

#[AsOrderLineSource('cart', kind: 'checkout')]
final class CartLineSource implements OrderLineSourceInterface
{
    public function __construct(
        private readonly Cart $cart,
    ) {
    }

    public function lines(WizardFormInterface $form): array
    {
        $lines = [];
        foreach ($this->cart->items() as $item) {
            $lines[] = new SourceLine(
                label: $item->product->title,
                quantity: $item->quantity,
                unitCents: $item->product->priceCents,
                taxCategory: TaxCategory::Standard,
                itemReference: 'shop:' . $item->product->sku,
                currency: 'EUR',
            );
        }

        return $lines;
    }
}
```

The class is autoconfigured. Two sources with the same key fail the container build. A source for a kind that is not
registered never adds lines.

## What the bundle enforces

- **Checked lines.** `SourceLine` refuses an empty label or item reference, one longer than 255 bytes or with control
  characters, a description longer than 2000 bytes or with control characters other than line breaks, a quantity
  outside 1 to 10 000, a unit price below zero or above 1 000 000 000 cents and a currency that is not three capital
  letters.
- **Known currency.** A line with a currency other than the order's is refused. Leave `currency` null to use the
  form's currency.
- **All or nothing per source.** A source that throws, returns anything but `SourceLine`s or a line in another currency
  adds no lines at all, and the bundle logs an error; the order then holds only the form's own lines. Your cart should
  not treat those items as sold: read what was bought from the order.
- **Server-side prices.** Totals and VAT are worked out by the bundle from the unit price, quantity and tax category,
  never taken from the browser.
- **Text only.** Labels and descriptions are always shown as text: HTML is escaped on the website, in mails and on
  invoices.

## Prices, VAT and availability

- `unitCents` includes VAT when the line has a tax category. The VAT rate is decided like for any other line, from the
  seller, the customer and the date.
- The lines are stored on the order (`hive_order_lines`) with the source key as `line-source:<key>` and their item
  reference. Changing the cart afterwards does not change the order.
- A line with an item reference reserves its quantity of that item, through the `AvailabilityInterface` that supports
  the reference (see [Availability and reservations](availability.md)). A new payment attempt reserves the items of the
  stored order again, not those of the current cart. Without such an availability nothing is held. Use your own prefix:
  references starting with `form:` belong to the bundle.

## Rules for your implementation

- `lines()` is called at most once per request and form (and again after a Messenger worker resets services), also
  while the visitor sees a price summary. Keep it fast and free of side effects; never empty the cart in it. Empty it
  when you hear the order was paid, for example from `OrderPaidEvent`.
- The key is stored on every order line. Use lowercase letters, digits and `_`, and do not rename it.
