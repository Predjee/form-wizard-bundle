# Writing a tax regime

> **Who is this for:** developers who sell from a country whose tax rules the bundle does not ship, or who want an
> external tax service to decide.
> **What you will know:** how to write, register and test a regime, and what to watch with an external service.

A regime is the tax rules of the countries it supports. The bundle ships `eu_vat` for sellers in the EU and `own_rates`
for every other country. A regime of yours replaces `own_rates` for the countries it supports, without configuration.
How a price reaches the regime is described in [Tax rates and decisions](tax.md).

## The contract

| `@api` type | You use it to |
|-------------|---------------|
| `Tax\Application\Regime\TaxRegimeInterface` | Implement the rules: `supports()`, `quote()`, `checkTaxId()`, `taxIdChangesTax()`, `taxesPerRegion()` |
| `Tax\Application\Regime\AsTaxRegime` | Register the class under an alias, with a priority above `own_rates` (any value above -1000) |
| `Tax\Application\Regime\TaxTransaction` | Read one sale: the seller's jurisdiction and registrations, the customer, the date, the lines |
| `Tax\Application\Regime\TaxLine` | Read one price: key, tax category, what is sold, amount in minor units, with or without tax |
| `Tax\Application\Regime\TaxQuote` | Answer with a `TaxDecision` per line key |
| `Tax\Application\Regime\CheckedTaxId` | Answer how far a customer's tax id was checked |
| `Shared\Domain\Tax\TaxDecision` | Say the category, rate in parts per million, jurisdiction, scheme, what was sold and the tax's name |

Rules that hold everywhere never reach you: an `exempt` price and a seller who charges no tax are exempt before the
bundle asks a regime.

## A regime with its own rates

```php
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Application\Regime\AsTaxRegime;
use Yiggle\Hive\Tax\Application\Regime\CheckedTaxId;
use Yiggle\Hive\Tax\Application\Regime\TaxQuote;
use Yiggle\Hive\Tax\Application\Regime\TaxRegimeInterface;
use Yiggle\Hive\Tax\Application\Regime\TaxTransaction;
use Yiggle\Hive\Tax\Domain\Model\TaxAddress;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;

#[AsTaxRegime('au_gst', priority: 10)]
final readonly class AustralianGst implements TaxRegimeInterface
{
    private const int GST_PPM = 100000;

    public function supports(TaxJurisdiction $seller): bool
    {
        return $seller->country === 'AU';
    }

    public function quote(TaxTransaction $transaction): TaxQuote
    {
        $abroad = $transaction->customer->country !== null && $transaction->customer->country !== 'AU';
        $decisions = [];
        foreach ($transaction->lines as $line) {
            $decisions[$line->key] = match (true) {
                $line->category === TaxCategory::Zero || $abroad && $line->supplyKind === SupplyKind::GoodsSent
                    => new TaxDecision($line->category, 0, $transaction->seller, TaxScheme::ZeroRated, $line->supplyKind, 'gst'),
                default => new TaxDecision($line->category, self::GST_PPM, $transaction->seller, TaxScheme::Origin, $line->supplyKind, 'gst'),
            };
        }

        return new TaxQuote($decisions);
    }

    public function checkTaxId(string $taxId, SupplyKind $sold, ?TaxAddress $customer): ?CheckedTaxId
    {
        $digits = preg_replace('/\D/', '', $taxId) ?? '';

        return \strlen($digits) === 11 ? new CheckedTaxId($digits, TaxIdCheck::FormatOnly) : null;
    }

    public function taxIdChangesTax(SupplyKind $sold): bool
    {
        return false;
    }

    public function taxesPerRegion(): bool
    {
        return false;
    }
}
```

- `quote()` answers every line key of the transaction; a missing key stops the calculation rather than sell without tax.
- `checkTaxId()` returns null for a number your country does not issue: the form then asks the visitor to correct it.
  Return `TaxIdCheck::Verified`, `NotRegistered` or `Unavailable` once you ask a register; only `FormatOnly` and
  `Verified` count for a decision.
- `taxIdChangesTax()` says whether a form selling to businesses needs a tax number question; the *Payment* tab and
  the form's *Overview* follow it.
- `taxesPerRegion()` says whether the seller's tax depends on their state or province; the shop settings ask for it
  only for a country whose regime returns true. `TaxJurisdiction::$subdivision` then holds the answer.

Add the tax's name in every language you serve, in the `yiggle_hive` domain:

```yaml
# translations/yiggle_hive.en.yaml
yiggle_hive:
  tax:
    name: { gst: GST }
    in_sentence: { gst: GST }
    number: { gst: ABN }
```

The shop settings take the seller's state or province (`TaxJurisdiction::$subdivision`) and customers' billing state
and postal code (`TaxAddress`), so a regime that charges per state reads both.

## A regime backed by an external tax service

A service such as Stripe Tax or Avalara decides a whole sale in one call, which `quote()` maps to one request: send the
lines with their keys, amounts and `amountIncludesTax`, and turn the answer into a decision per key.

- The price calculator runs on every step the visitor changes. Cache a quote per transaction (lines, customer address,
  date) for the visit, and keep the request within a second or two.
- Throw only when you cannot decide at all: the request then ends with an error, as with any service that is down.
  Never fall back to 0%, which would sell without the tax the seller owes.
- The decision is stored on every order line and never asked again. Recording the sale with the service once the order
  is paid is the regime's job today, in a listener on `Ordering\Domain\Event\OrderPaidEvent`.

## Testing a regime

Unit test the rules with a `TaxTransaction` and `TaxLine`s, and the registration with a functional test that saves the
shop settings in your country and asks `TaxRegimeInterface::quote()` through the price calculator. Run the bundle's
decision matrix (`tests/Fixtures/tax-decisions.json`) as an example of cases per answer.
