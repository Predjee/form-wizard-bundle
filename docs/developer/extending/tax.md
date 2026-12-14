# Tax rates and decisions

> **Who is this for:** developers whose shop needs other tax rules than the bundle's.
> **What you will know:** how the bundle decides tax on a sale, where the rates come from, and how to add a tax regime.

| `@api` type | Role |
|-------------|------|
| `Tax\Application\Regime\TaxRegimeInterface` | The tax rules of the countries it supports: decides every line of one sale in one quote. |
| `Tax\Application\Regime\AsTaxRegime` | Registers a regime under an alias, with an optional priority. |
| `Tax\Application\Regime\TaxTransaction` | One sale: the seller's jurisdiction and registrations, the customer, the date and the `TaxLine`s. |
| `Tax\Application\Regime\TaxLine` | One price: key, category, what is sold, amount in minor units, with or without tax. |
| `Tax\Application\Regime\TaxQuote` | The regime's answer: a `TaxDecision` per line key. |
| `Tax\Application\SellerTaxProfileInterface` | The seller's jurisdiction (a country, optionally a subdivision), whether they charge tax, and where else they are registered for tax. |
| `Shared\Domain\Tax\TaxCategory` | `standard`, `reduced`, `reduced_2`, `zero`, `exempt`: what an editor picks on a price field. |
| `Shared\Domain\Tax\SupplyKind` | `admission`, `virtual_event`, `service`, `goods_sent`, `goods_collected`, `digital`: what is sold, which decides whose VAT applies abroad. |
| `Shared\Domain\Tax\TaxDecision` | The outcome, stored on every order line: category, rate in parts per million (`ratePpm`, 210000 is 21%), jurisdiction, scheme, what was sold. |
| `Shared\Domain\Tax\TaxJurisdiction` | Where the rate applies: a country, optionally an ISO 3166-2 subdivision and a locality (`NL`, `US-CA`, `US-CA:LOS_ANGELES`). |
| `Shared\Domain\Tax\TaxScheme` | `origin` (the seller's rate), `destination` (the customer's), `reverse_charge`, `zero_rated`, `exempt`. |

## How a price gets its VAT

An editor picks a category on the price field, never a rate ([ADR 019](../../adr/019-order-in-core-shop-in-bridge-product-in-pim.md),
[ADR 021](../../adr/021-shop-settings-and-tax-rates.md)). What is sold, the *supply kind*, decides whose VAT applies
to a customer abroad ([ADR 027](../../adr/027-vat-follows-the-place-of-supply.md)). It belongs to what is sold, never
to the form ([ADR 041](../../adr/041-tax-facts-belong-to-seller-and-product.md)): a source line or source option gives
its own, else the `supplyKind` key of the price field's config (`SupplyKind::CONFIG_KEY`), else `admission`. The form
builder offers no supply kind; a host that writes fields itself may set the key.
While the receipt is calculated, every taxed price becomes a `TaxLine` and the whole sale one `TaxTransaction`:

1. A seller who does not charge tax: no `TaxLine` at all. The line carries no tax decision, the receipt no tax row and
   the order line no tax; a seller outside tax is not the same as an exempt sale.
   An `exempt` price of a seller who does charge tax: `exempt`, 0%, in every country.
2. The other lines go to the regime of the seller's country, in one call. The bundle ships two: the EU VAT regime
   (`eu_vat`) for a seller in an EU member state, which decides each line as follows, and `own_rates` for every
   other country, which charges the seller's own rate for the category to every customer (`origin`, in the seller's
   jurisdiction) and knows no cross-border rules. A missing own rate logs an error and charges 0%.
3. A customer in the seller's country, or no customer country: `origin`, the seller's rate.
4. Otherwise by supply kind:

| Supply kind | Consumer abroad | Business with a valid EU VAT number | Customer outside the EU |
|---|---|---|---|
| `admission`, `goods_collected` | `origin`, seller's rate | `origin`, seller's rate | `origin`, seller's rate |
| `service` | `origin`, seller's rate | `reverse_charge`, 0% | consumer `origin`, business `zero_rated` 0% |
| `goods_sent` | above the EU threshold `destination`, their rate; below it `origin` | `reverse_charge`, 0% | `zero_rated`, 0% (export) |
| `digital` | above the EU threshold `destination`, their rate; below it `origin` | `reverse_charge`, 0% | where the seller is registered `destination`, their rate; elsewhere `origin`, seller's rate |
| `virtual_event` | `destination`, their rate, no threshold | `reverse_charge`, 0% | `origin`, seller's rate |

A billing country alone does not prove where a consumer of an electronic service is (Implementing Regulation 282/2011,
art. 24b), so outside the EU something digital and an online event keep the seller's VAT unless the seller is
registered in the customer's country.

The EU threshold is the seller's answer in the shop settings, read by the EU regime only: more
than EUR 10,000 a year in goods sent and digital services to consumers in other EU countries, or registered for OSS.
The bundle does not count it. The countries outside the EU where the seller is registered for VAT come from
`SellerTaxProfileInterface::registrations()` (ADR 028); a consumer or business there buying something digital
pays that country's rate, and a registered country without a rate logs an error and charges 0%. Admission to an event abroad, catering, passenger transport, services related to land
and margin schemes are not covered; a regime of your own with a higher priority can take them over.

A customer country that is not a two-letter code, or an EU country without a rate for the category, falls back to the
seller's rate and logs a warning. Order lines placed before 0.6 have no supply kind (`TaxDecision::$supplyKind` is null). A seller country without a rate logs an error and charges 0%.

The decision is stored on the order line (`OrderLineInterface::getTaxDecision()`), so a later rate change never alters an order.
The rounding is the same for every decision: per line, half up to whole minor units.

## Where the rates come from

- **Bundled rates** in `config/tax/rates.php`: every EU member state, each category with the date it applies from, kept
  current by bundle releases. `reduced` is a country's higher reduced rate, `reduced_2` its lower one.
  `config/tax/rates-outside-eu.php` holds the United Kingdom, Norway and Switzerland in the same shape.
- **Administrator rates** in `hive_tax_rates`, in parts per million (`rate_ppm`), for the seller's country anywhere:
  a rate with a start date from today on, added in the shop settings. They
  are never changed, and once in force never deleted; a correction is a new entry. An entry that has not started yet
  may be removed.

For a country, category and date the rate with the latest start date on or before that date applies; on the same
date the administrator's wins. There is no configuration key for rates: administrators keep them current, and a
developer who needs other rates or rules adds a regime.

## Another source for the official rates

The weekly check (`commerce.tax_rate_check.enabled`) reads the official rates through
`Tax\Application\Official\OfficialTaxRateSourceInterface`. The bundle's implementation asks the European
Commission's Taxes in Europe Database. Alias the interface to your own service to read another source; return every
standard and reduced rate of the asked member states as `OfficialTaxRate`s, and throw `OfficialTaxRatesUnavailable`
when the source cannot be read. What a source returns is only compared and shown; it is never charged.

## Adding a tax regime

A full guide with a regime for another country and notes on external tax services is in
[Writing a tax regime](tax-regime.md).

Implement `TaxRegimeInterface` and mark the class with `#[AsTaxRegime('alias')]`. The bundle asks the regimes, highest
priority first, whether they support the seller's jurisdiction; the first that does quotes every sale. `own_rates`
supports every country at the lowest priority, so a regime for a country replaces it there without further setup. Return a
decision for every line key of the transaction: a missing one stops the calculation with an error, never a price
without tax.

```php
#[AsTaxRegime('ch_vat', priority: 10)]
final readonly class SwissVat implements TaxRegimeInterface
{
    public function supports(TaxJurisdiction $seller): bool
    {
        return $seller->country === 'CH';
    }

    public function quote(TaxTransaction $transaction): TaxQuote
    {
        $decisions = [];
        foreach ($transaction->lines as $line) {
            $decisions[$line->key] = new TaxDecision($line->category, 81000, $transaction->seller, TaxScheme::Origin, $line->supplyKind);
        }

        return new TaxQuote($decisions);
    }

    public function checkTaxId(string $taxId, SupplyKind $sold, ?TaxAddress $customer): ?CheckedTaxId
    {
        return null;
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

A regime runs on the server only, with answers that passed validation. Exempt lines and a seller who charges no tax
never reach it. `checkTaxId()` returns `null` for a tax id the regime does not know, and `taxIdChangesTax()` says
whether a business customer's tax id can change the tax, so a form selling to businesses needs a tax id question.
`taxesPerRegion()` says whether the seller's state or province matters; the shop settings only ask for it then.

Each decision carries the regime's name of the tax (`TaxDecision::$taxName`: `vat` for `eu_vat`, `tax` otherwise, up to
30 lowercase letters, digits or `_`). Receipts, mails, invoices and the admin show it through three translation keys in
the `yiggle_hive` domain, which a regime with its own name adds in every language it serves:

```yaml
yiggle_hive:
  tax:
    name: { gst: GST }              # at the start of a label: "GST 10%"
    in_sentence: { gst: GST }       # inside a sentence: "Subtotal excl. GST"
    number: { gst: 'ABN' }          # the tax number on invoices
```

## Who buys

The customer side of the question comes from who buys and where, and from the form's answers. Who buys and where
is the form's own *Payment* tab answer (`PaymentSettings::getBuyers()` and `getSalesRegion()`, null while the form
follows the shop), else the shop settings. The answers that count come from the fields with a role (`Form\Domain\FieldType\FieldRole`: `billing_country`,
`billing_region`, `billing_postal_code`, `company_name`, `tax_id`). A form for consumers never asks as a business and a
form for the own country never with another country; once a form sells abroad any existing country counts, and the
regime decides what it changes. Only visible answers count. The order keeps the result as
`OrderInterface::getCustomer()`, a `Tax\Domain\Model\CustomerTaxProfile` with the address (`address()`: a
`TaxAddress` of country, subdivision and postal code), whether the customer buys as a business, the company name and
the tax id.

The regime of the seller's country reads the tax id: `TaxRegimeInterface::checkTaxId()` returns it as the tax office
writes it with a `TaxIdCheck` (`format_only`, `verified`, `not_registered`, `unavailable`), or null for a number it
does not know, which the form refuses. `taxIdChangesTax()` says whether a form selling to businesses needs the
question; a form asks it when the number changes the tax of any kind it sells, and checks it as that kind. `own_rates` takes any number for the invoice. `eu_vat` takes an EU VAT number in the format of the state that
issued it and, when the shop settings turn on the check, asks the EU VAT register (VIES) for a number of the customer's
own country: a fixed European Commission host, a five-second timeout, cached answers and
`spam_protection.max_vat_checks` checks per IP address. An `unavailable` number is never reverse charged.

## Who sells

`SellerTaxProfileInterface` answers the country and VAT status an administrator saved in the shop settings (see
[Shop settings](../../user/shop-settings.md)); until they are saved, a Dutch seller who charges VAT. Alias the
interface to your own service only when the seller follows from something else, such as the webspace:

```yaml
Yiggle\Hive\Tax\Application\SellerTaxProfileInterface: '@App\Tax\BelgianSeller'
```
