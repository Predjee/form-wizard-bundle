# Tax rates and decisions

> **Who is this for:** developers whose shop needs other VAT rules than the bundle's.
> **What you will know:** how the bundle decides VAT on a price, where the rates come from, and how to replace the rules.

| `@api` type | Role |
|-------------|------|
| `Commerce\Application\Tax\TaxRateResolverInterface` | Decides the VAT on one price. Implement it to replace the rules. |
| `Commerce\Application\Tax\TaxQuestion` | What the decision depends on: category, seller country and VAT status, customer country and type, date. |
| `Commerce\Application\Tax\SellerTaxProfileInterface` | The seller's country and whether they charge VAT. |
| `Form\Domain\Vat\TaxCategory` | `standard`, `reduced`, `reduced_2`, `zero`, `exempt`: what an editor picks on a price field. |
| `Form\Domain\Vat\TaxDecision` | The outcome, stored on every order line: category, rate in basis points, country, scheme. |
| `Form\Domain\Vat\TaxScheme` | `domestic`, `other_eu_country`, `reverse_charge`, `exempt`, `outside_eu`. |

## How a price gets its VAT

An editor picks a category on the price field, never a rate ([ADR 019](../../adr/019-order-in-core-shop-in-bridge-product-in-pim.md),
[ADR 021](../../adr/021-shop-settings-and-tax-rates.md)). While the price is calculated, the resolver turns the
category into a decision. The default rules, in order:

1. A seller who does not charge VAT, or an `exempt` price: `exempt`, 0%.
2. A customer in the seller's country, or no customer country: `domestic`, the seller's rate.
3. A customer outside the EU: `outside_eu`, 0%.
4. A business with a valid VAT number in another EU country: `reverse_charge`, 0%.
5. Anyone else in another EU country: `other_eu_country`, that country's rate.

A customer country that is not a two-letter code, or an EU country without a rate for the category, falls back to the
seller's rate and logs a warning. A seller country without a rate logs an error and charges 0%.

The decision is stored on the order line (`OrderLine::getTaxDecision()`), so a later rate change never alters an order.
The rounding is the same for every decision: per line, half up to whole cents.

## Where the rates come from

- **Bundled rates** in `config/tax/rates.php`: every EU member state, each category with the date it applies from, kept
  current by bundle releases. `reduced` is a country's higher reduced rate, `reduced_2` its lower one.
- **Administrator rates** in `fw_tax_rates`: a rate with a start date from today on, added in the shop settings. They
  are never changed, and once in force never deleted; a correction is a new entry. An entry that has not started yet
  may be removed.

For a country, category and date the rate with the latest start date on or before that date applies; on the same
date the administrator's wins. There is no configuration key for rates: administrators keep them current, and a
developer who needs other rates or rules replaces the resolver.

## Replacing the rules

Implement `TaxRateResolverInterface` and alias the interface to your service to replace the rules completely, or
decorate it to change one case and ask the inner resolver for the rest:

```yaml
# config/services.yaml
App\Tax\MyTaxRateResolver:
    decorates: Yiggle\FormWizardBundle\Commerce\Application\Tax\TaxRateResolverInterface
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

A VAT number counts only in the format of the state that issued it (`Commerce\Domain\Shop\VatNumber`) and only for a
customer of that state. When the shop settings turn on the VAT number check, the EU VAT register (VIES) is asked through
the internal `VatNumberRegistryInterface`: a fixed European Commission host, a five-second timeout, cached answers and
`spam_protection.max_vat_checks` checks per IP address. `CustomerTaxProfile::$vatNumberCheck` says how far the number
was checked: `format_only`, `confirmed`, or `pending` when the register could not answer. A pending number is never
reverse charged.

## Who sells

`SellerTaxProfileInterface` answers the country and VAT status an administrator saved in the shop settings (see
[Shop settings](../../user/shop-settings.md)); until they are saved, a Dutch seller who charges VAT. Alias the
interface to your own service only when the seller follows from something else, such as the webspace:

```yaml
Yiggle\FormWizardBundle\Commerce\Application\Tax\SellerTaxProfileInterface: '@App\Tax\BelgianSeller'
```
