# ADR 026: Keep the tax category with what is sold and let administrators choose which categories their shop uses

## Status

Accepted (2026-12-09). Amends [ADR 021](021-shop-settings-and-tax-rates.md), points 2 and 4. Amended by [ADR 029](029-tax-regimes-around-a-neutral-core.md): its rules are those of the EU VAT regime, around a neutral core.

## Context

ADR 021 splits VAT into a category on what is sold (the price field) and a rate per country, category and date that
the shop keeps (`TaxRates`, *Shop settings*). Two things in the code do not fit where the package goes with ADR 023:

- **The category lives in `Form`.** `TaxCategory`, `TaxDecision` and `TaxScheme` are in `Form\Domain\Vat` because
  forms were the first thing sold. From 0.7 the catalog gives every variant a tax category (ADR 023) and the shop
  adds shipping lines with one. `Catalog` would have to depend on `Form` to name a category, and `Form` would stay
  the owner of a concept it only uses.
- **The seller's categories are fixed by the bundled data.** *Shop settings* lists one row per category the bundled
  rates know for the seller's country (`SellerTaxRateSchedule`), and `AddTaxRateMessageHandler` refuses a category
  the country has no bundled rate for. A Dutch seller always sees *standard* and *reduced* and can never use a second
  reduced rate of their own, so the price field never offers one (`SellerTaxRatePercentages`).

`TaxCategory`, `TaxDecision` and `TaxScheme` are new in 0.6, which is not released, so they can still move without a
break.

## Decision

1. **The category is shared, the rate is the shop's.**
   - `TaxCategory`, `TaxScheme` and `TaxDecision` move from `Form\Domain\Vat` to `Shared\Domain\Tax`, keep `@api` and
     keep their cases and values. `Form` (price field), `Catalog` (variant, later) and `Commerce` (order lines,
     shipping) all read them from there.
   - `VatPart` and `DiscountVat` stay in `Form\Domain\Vat`: they are about how a form shows its
     prices.
   - The percentage stays in `Commerce` (`TaxRates`, `TaxRateResolverInterface`, `hive_tax_rates`). Neither a form, a
     product nor a PIM attribute ever holds a percentage: the rate follows the customer's country, type and date
     (ADR 019, point 1).

2. **The administrator chooses which categories the shop uses.**
   - *Shop settings > VAT rates* is one list of the seller's rates with an *Add rate* button. A rate is a category
     (*Hoog tarief*, *Laag tarief*, *Tweede laag tarief*), a percentage and a start date.
   - Every category in `SellerTaxRateSchedule::CATEGORIES` can be chosen. `SellerTaxRateSchedule::types()` gives each
     with the rate in force today, bundled or added, as the suggestion the admin fills in; a category without one
     starts empty. *Zero* needs no rate and stays offered on every price field; *exempt* stays the seller's VAT
     status (ADR 021, point 3).
   - `AddTaxRateMessageHandler` accepts a category the country has no bundled rate for. The start date rules of
     ADR 021 stay: no date in the past, an entry that took effect is never edited or deleted.
   - The price field offers *Standard*, *Reduced*, *Zero* and *No VAT* as before, and *Second reduced* once it has a
     rate in force today, bundled or added (`SellerTaxRatePercentages`, `FieldMetadataFactory`). A second reduced
     rate the administrator adds is therefore offered from its start date, not before. *Standard* and *Reduced* stay
     offered without a rate so a price field still saves with commerce off.
   - The category names in the admin follow what the tax authority calls them and show the rate, never the enum
     values: NL *Hoog tarief (21%)*, *Laag tarief (9%)*, *Tweede laag tarief*, *Nultarief*; EN *Standard rate*,
     *Reduced rate*, *Second reduced rate*, *Zero rate*. The setup check and the price field use the same names.

3. **Other countries keep the bundled rates.** Cross-border rates (OSS) come from the bundled data; the administrator
   only adds an entry for another country to correct or anticipate one, as ADR 021 allows. The list on *Shop
   settings* shows the seller's own country.

4. **No categories of the administrator's own making.** Names such as *Books* or *Lodging* need a rate per member
   state for each; ADR 021 rejected that and it stays rejected. A later product-kind mapping adds cases to
   `TaxCategory` without breaking stored configuration.

```mermaid
flowchart LR
    Field[Form: price field] -->|category| Cat[Shared: TaxCategory]
    Variant[Catalog: variant, 0.7] -->|category| Cat
    Cat --> Resolver[Commerce: TaxRateResolver]
    Rates[Commerce: TaxRates<br/>bundled + administrator] --> Resolver
    Resolver -->|TaxDecision| Line[Commerce: order line]
```

## Consequences

*Positive.* A seller uses the categories their business needs, not those the bundled data happened to list. The
catalog names a tax category without depending on `Form`. The split is the same for forms, products and shipping:
the thing sold carries a category, the shop decides the percentage.

*Negative.* An administrator can add a category whose rate is wrong for their country; the setup check and the
*set by you* marker of ADR 021 keep it visible, but the bundle cannot prevent it. Thirty-odd files change their
import of `TaxCategory`.

## Alternatives considered

- **Category in `Commerce`:** `Commerce` is optional, and a price field must name its category with commerce off.
- **Category in `Form`, with `Catalog` depending on `Form`:** the catalog would depend on the form builder for one
  enum, and the dependency would grow every time tax gains a concept.
- **Free categories with an administrator's name:** see point 4.
- **Percentage on the product or in the PIM:** the rate depends on the customer's country and the date; a product
  cannot hold it (ADR 019).

## Affected contexts

`Shared` (domain: `TaxCategory`, `TaxScheme`, `TaxDecision`), `Form` (price field, pricing), `Commerce` (tax rates,
shop settings, resolver), and `Catalog` from 0.7.

## Enforcement

- `deptrac.php`: `Shared` depends on no context, so the moved types cannot reach back into `Form` or `Commerce`.
- The public API test keeps `@api` on the moved types.
- A unit test on `SellerTaxRatePercentages` and a functional test on adding a rate: a category without a bundled rate
  for the seller's country can be added and is then offered on the price field.
- `TaxDecisionMatrixTest` (`tests/Fixtures/tax-decisions.json`) gains a case for an added category.
