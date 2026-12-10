# Tax rates and decisions

> **Who is this for:** developers whose shop needs other VAT rules than the bundle's.
> **What you will know:** how the bundle decides VAT on a price, where the rates come from, and how to replace the rules.

| `@api` type | Role |
|-------------|------|
| `Commerce\Application\Tax\TaxRateResolverInterface` | Decides the VAT on one price. Implement it to replace the rules. |
| `Commerce\Application\Tax\TaxQuestion` | What the decision depends on: category, what is sold, seller country, VAT status and EU threshold, customer country and type, date. |
| `Commerce\Application\Tax\SellerTaxProfileInterface` | The seller's country, whether they charge VAT, and whether they are above the EU threshold. |
| `Shared\Domain\Tax\TaxCategory` | `standard`, `reduced`, `reduced_2`, `zero`, `exempt`: what an editor picks on a price field. |
| `Shared\Domain\Tax\SupplyKind` | `admission`, `virtual_event`, `service`, `goods_sent`, `goods_collected`, `digital`: what is sold, which decides whose VAT applies abroad. |
| `Shared\Domain\Tax\TaxDecision` | The outcome, stored on every order line: category, rate in parts per million (`ratePpm`, 210000 is 21%), jurisdiction, scheme, what was sold. |
| `Shared\Domain\Tax\TaxJurisdiction` | Where the rate applies: a country, optionally an ISO 3166-2 subdivision and a locality (`NL`, `US-CA`, `US-CA:LOS_ANGELES`). |
| `Shared\Domain\Tax\TaxScheme` | `origin` (the seller's rate), `destination` (the customer's), `reverse_charge`, `zero_rated`, `exempt`. |

## How a price gets its VAT

An editor picks a category on the price field, never a rate ([ADR 019](../../adr/019-order-in-core-shop-in-bridge-product-in-pim.md),
[ADR 021](../../adr/021-shop-settings-and-tax-rates.md)). What is sold, the *supply kind*, decides whose VAT applies
to a customer abroad ([ADR 027](../../adr/027-vat-follows-the-place-of-supply.md)): a form has one
(`PaymentSettings::getSupplyKind()`, `admission` by default), and a source line or source option may give its own.
While the price is calculated, the resolver turns the category into a decision:

1. A seller who does not charge VAT, or an `exempt` price: `exempt`, 0%.
2. A customer in the seller's country, or no customer country: `origin`, the seller's rate.
3. Otherwise by supply kind:

| Supply kind | Consumer abroad | Business with a valid EU VAT number | Customer outside the EU |
|---|---|---|---|
| `admission`, `goods_collected` | `origin`, seller's rate | `origin`, seller's rate | `origin`, seller's rate |
| `service` | `origin`, seller's rate | `reverse_charge`, 0% | consumer `origin`, business `zero_rated` 0% |
| `goods_sent` | above the EU threshold `destination`, their rate; below it `origin` | `reverse_charge`, 0% | `zero_rated`, 0% |
| `digital` | above the EU threshold `destination`, their rate; below it `origin` | `reverse_charge`, 0% | where the seller is registered `destination`, their rate; elsewhere `zero_rated`, 0% |
| `virtual_event` | `destination`, their rate, no threshold | `reverse_charge`, 0% | `zero_rated`, 0% |

The EU threshold is the seller's answer in the shop settings (`SellerTaxProfileInterface::isAboveEuThreshold()`): more
than EUR 10,000 a year in goods sent and digital services to consumers in other EU countries, or registered for OSS.
The bundle does not count it. The countries outside the EU where the seller is registered for VAT come from
`SellerTaxProfileInterface::registeredOutsideEu()` (ADR 028); a consumer or business there buying something digital
pays that country's rate, and a registered country without a rate logs an error and charges 0%. Admission to an event abroad, catering, passenger transport, services related to land
and margin schemes are not covered; replace the resolver for those.

A customer country that is not a two-letter code, or an EU country without a rate for the category, falls back to the
seller's rate and logs a warning. Order lines placed before 0.6 have no supply kind (`TaxDecision::$supplyKind` is null). A seller country without a rate logs an error and charges 0%.

The decision is stored on the order line (`OrderLine::getTaxDecision()`), so a later rate change never alters an order.
The rounding is the same for every decision: per line, half up to whole cents.

## Where the rates come from

- **Bundled rates** in `config/tax/rates.php`: every EU member state, each category with the date it applies from, kept
  current by bundle releases. `reduced` is a country's higher reduced rate, `reduced_2` its lower one.
  `config/tax/rates-outside-eu.php` holds the United Kingdom, Norway and Switzerland in the same shape.
- **Administrator rates** in `hive_tax_rates`: a rate with a start date from today on, added in the shop settings. They
  are never changed, and once in force never deleted; a correction is a new entry. An entry that has not started yet
  may be removed.

For a country, category and date the rate with the latest start date on or before that date applies; on the same
date the administrator's wins. There is no configuration key for rates: administrators keep them current, and a
developer who needs other rates or rules replaces the resolver.

## Another source for the official rates

The weekly check (`commerce.tax_rate_check.enabled`) reads the official rates through
`Commerce\Application\Tax\Official\OfficialTaxRateSourceInterface`. The bundle's implementation asks the European
Commission's Taxes in Europe Database. Alias the interface to your own service to read another source; return every
standard and reduced rate of the asked member states as `OfficialTaxRate`s, and throw `OfficialTaxRatesUnavailable`
when the source cannot be read. What a source returns is only compared and shown; it is never charged.

## Replacing the rules

Implement `TaxRateResolverInterface` and alias the interface to your service to replace the rules completely, or
decorate it to change one case and ask the inner resolver for the rest:

```yaml
# config/services.yaml
App\Tax\MyTaxRateResolver:
    decorates: Yiggle\Hive\Commerce\Application\Tax\TaxRateResolverInterface
    arguments: ['@.inner']
```

The resolver runs on the server only. Never pass it a country or customer type the browser posted without validating
it first.

## Who buys

The customer side of the question comes from the form: the *Payment* tab answers (`PaymentSettings::getBuyers()`,
`getSalesRegion()`) and the answers to the fields with a role (`Form\Domain\FieldType\FieldRole`). A form for consumers
never asks as a business, a form for the own country never with another country, and a country outside the EU counts
as the seller's country. Only visible answers count. The order keeps the result as `Order::getCustomer()`, a
`Commerce\Domain\Model\CustomerTaxProfile` with the country, whether the customer buys as a business, the company name
and the VAT number.

A VAT number counts only in the format of the state that issued it and only for a customer of that state. When the
shop settings turn on the VAT number check, the bundle asks the EU VAT register (VIES): a fixed European Commission
host, a five-second timeout, cached answers and `spam_protection.max_vat_checks` checks per IP address. Neither the
format rules nor the register lookup is an extension point. `CustomerTaxProfile::$vatNumberCheck` says how far the number
was checked: `format_only`, `confirmed`, or `pending` when the register could not answer. A pending number is never
reverse charged.

## Who sells

`SellerTaxProfileInterface` answers the country and VAT status an administrator saved in the shop settings (see
[Shop settings](../../user/shop-settings.md)); until they are saved, a Dutch seller who charges VAT. Alias the
interface to your own service only when the seller follows from something else, such as the webspace:

```yaml
Yiggle\Hive\Commerce\Application\Tax\SellerTaxProfileInterface: '@App\Tax\BelgianSeller'
```
