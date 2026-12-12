# Availability and reservations

> **Who is this for:** developers whose forms sell something with limited stock that lives outside the form, such as
> products in a shop.
> **What you will know:** how the bundle counts and holds places, and how to plug in stock kept elsewhere.

| `@api` type | Role |
|-------------|------|
| `Submission\Application\Availability\AvailabilityInterface` | Units left of an item, and reserving, confirming and releasing them for a submission. Implement it for your own stock. |
| `Submission\Application\Availability\ItemUnavailable` | Thrown by `reserve()` when fewer units are left than asked. |
| `Submission\Domain\Model\ItemReference` | What a reservation holds units of: `form:…` for the bundle's own items, anything else for yours. |

## How places are held

A form with *Limit the number of registrations* and every choice option with *Places* are items with a limit. When a
submission is placed, the bundle reserves one place of each item it takes, in the same transaction and under the
form's row lock, so two visitors can never take the last place:

1. **Reserve** when the submission is stored. A free submission is confirmed at once; one that waits for a payment
   holds its places for `capacity.reservation_minutes` (default 30, at most one day).
2. **Reserve again** when a payment attempt starts, a retry included. The places are checked again first: when they
   were taken meanwhile, the visitor sees a plain "sold out" message instead of being sent to pay.
3. **Confirm** when the payment completes. A confirmed reservation does not expire. A payment that completes after
   its hold lapsed or its places were released still confirms them: the customer paid. When fewer places were left by
   then, the bundle keeps how many it takes beyond the limit and shows the registration as *Over the limit* in the
   inbox, the organisation mail and the form overview. Your own availability decides how to report an overbooking.
4. **Release** when the latest payment fails, expires or is cancelled, or when it could not start. An editor who
   refunds an order can also tick *Release the place for someone else* in the refund dialog; the places are released
   once the provider confirms the refund (`OrderRefundedEvent`).

Reservations are stored in `hive_reservations`, one row per submission and item. Only a stored submission reserves;
viewing a form or filling it in never holds anything, so opening many sessions cannot block stock.

## Plugging in your own stock

Implement the interface; it is autoconfigured, so every service that implements it takes part. `supports()` claims
the item references it knows, and confirm and release are called on every availability for each submission.

```php
use Yiggle\Hive\Submission\Application\Availability\AvailabilityInterface;
use Yiggle\Hive\Submission\Application\Availability\ItemUnavailable;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;

final class WarehouseAvailability implements AvailabilityInterface
{
    public function __construct(private Warehouse $warehouse) {}

    public function supports(ItemReference $item): bool
    {
        return str_starts_with($item->value, 'sku:');
    }

    public function left(ItemReference $item): ?int
    {
        return $this->warehouse->free(substr($item->value, 4));
    }

    public function reserve(ItemReference $item, int $quantity, string $submissionUuid, \DateTimeImmutable $until): void
    {
        // Lock the stock row, check, then hold. Calling it again for the same submission renews the hold.
        $left = $this->warehouse->hold(substr($item->value, 4), $quantity, $submissionUuid, $until);
        if ($left < 0) {
            throw new ItemUnavailable($item, $quantity, $left + $quantity);
        }
    }

    public function confirm(string $submissionUuid): void
    {
        $this->warehouse->commit($submissionUuid);
    }

    public function release(string $submissionUuid): void
    {
        $this->warehouse->free($submissionUuid);
    }
}
```

Rules for an implementation:

- `reserve()` decides alone and must be safe against two requests at the same moment: lock the stock row (`SELECT …
  FOR UPDATE`) or use a conditional update, never read-then-write.
- `reserve()` receives `$until`; let holds expire on their own, since a visitor who leaves never calls release.
- `confirm()` and `release()` are called for every submission, also ones without your items: do nothing then.
- The bundle's own references (`form:`) are handled by the bundle; do not claim them.

In 1.0 the bundle reserves only its own items. Option sources that give an option your item reference follow with
the shop extension points.
