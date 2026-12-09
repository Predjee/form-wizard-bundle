# ADR 027: Decide whose VAT applies from what is sold, not only from where the customer lives

## Status

Proposed (2026-12-09). Amends [ADR 019](019-order-in-core-shop-in-bridge-product-in-pim.md) and
[ADR 021](021-shop-settings-and-tax-rates.md) on cross-border decisions.

## Context

`TaxRateResolver` decides the VAT of a price from the seller, the customer and the tax category (ADR 026). For a
customer outside the seller's country it applies one rule to everything:

- a consumer in another EU country pays that country's rate (`TaxScheme::OtherEuCountry`);
- a business in another EU country with a valid VAT number pays no VAT (`TaxScheme::ReverseCharge`);
- anyone outside the EU pays no VAT (`TaxScheme::OutsideEu`).

That rule is right for one kind of sale only: goods sent to, or digital services used by, a consumer abroad, by a
seller above the EU threshold. EU VAT decides the *place of supply* from what is sold (Directive 2006/112/EC,
articles 44, 45, 53, 54, 58 and 59c, and the distance sales rules of article 33):

| What is sold | Consumer | Business with a valid EU VAT number |
|---|---|---|
| Admission to an event or activity on location (ticket, course day, guided walk) | where it takes place | where it takes place, **no reverse charge** |
| Another service (membership, fee, advice) | the seller's country, also outside the EU | the customer's country, reverse charged |
| Goods sent to the customer | the customer's country, or the seller's below the threshold | the customer's country, intra-community supply at 0% |
| Goods collected at the seller or the event | the seller's country | the seller's country |
| Digital services (download, online access, streaming) | the customer's country, or the seller's below the threshold | the customer's country, reverse charged |

The **threshold** is EUR 10,000 a calendar year of cross-border sales of goods sent and digital services to
consumers in other EU countries together (article 59c). Below it the seller charges their own VAT, unless they chose
to register for the One Stop Shop (OSS).

Most forms sell admission to something that takes place in the seller's country. With today's rule a Belgian walker
of the Dutch avond4daagse pays Belgian VAT, a German company buying tickets gets them reverse charged, and an American
pays no VAT at all. All three are wrong, and the invoice repeats the mistake. A small seller selling a download
across the border charges foreign VAT they do not owe.

0.6 is not released, so the decision and the stored order lines can still change without a migration of released
data.

## Decision

1. **Every price says what kind of supply it is.** `Shared\Domain\Tax\SupplyKind` (`@api`, next to `TaxCategory`):
   `Admission`, `Service`, `GoodsSent`, `GoodsCollected` and `Digital`.
   - A form has one supply kind for all its prices, stored with its payment settings; the default is `Admission`.
   - A developer's source can give a line its own: `SourceLine::$supplyKind` and `SourceOption::$supplyKind`
     (optional, the form's applies when null), as with the tax category.
   - The catalog (0.7) gives a product type a supply kind, and the shop's shipping lines are `GoodsSent`. The PIM
     carries it as an attribute next to the tax category, never a rate.

2. **The resolver decides from the supply kind.** `TaxQuestion` gains `supplyKind` (default `Admission`) and
   `sellerAboveEuThreshold`. `TaxRateResolver::decide()` follows the table above:
   - `Admission` and `GoodsCollected` use the seller's country, for every customer, and never reverse charge.
     Admission abroad is out of scope: the place is the seller's country until a form can say where its event
     takes place (see *Alternatives*).
   - `Service` uses the seller's country for a consumer anywhere; a business with a valid VAT number in another EU
     country is reverse charged, a business outside the EU pays none (`OutsideEu`).
   - `GoodsSent` and `Digital` to a consumer in another EU country use that country's rate when the seller is above
     the threshold, otherwise the seller's. A business with a valid EU VAT number is reverse charged. Outside the EU
     no VAT applies (`OutsideEu`).
   - The seller without VAT (ADR 021, point 3) and `TaxCategory::Exempt` still give `Exempt`, before any of this.
   - A rate the customer's country lacks still falls back to the seller's, as now.

3. **The threshold is one question in the shop settings.** *Shop settings > VAT*: "Do you sell more than EUR 10,000
   a year in goods sent or digital services to consumers in other EU countries, or are you registered for OSS?",
   *No* by default (`ShopSettings::$aboveEuThreshold`). Only sellers who sell goods sent or digital services see it.
   The bundle does not count the turnover: it cannot see sales outside it, and the seller's accountant decides.

4. **The order line keeps the supply kind.** `OrderLine` stores it next to the tax decision (`supply_kind`), so an
   invoice and a later check show why a rate applied. The unreleased 0.6 migration adds the column (ADR 012).

5. **A form only asks what its supply kind needs.** A VAT number only changes the VAT of `Service`, `GoodsSent` and
   `Digital`. A form whose prices are all `Admission` or `GoodsCollected` asks no VAT number for tax, and its
   *Customers* part says so. A business that wants its details on the invoice can still give them.

```mermaid
flowchart TD
    Q[TaxQuestion] --> X{Seller charges VAT<br/>and not exempt?}
    X -- no --> E[Exempt]
    X -- yes --> K{Supply kind}
    K -- Admission / GoodsCollected --> S[Seller's country]
    K -- Service --> SB{Business with valid<br/>VAT number abroad?}
    SB -- EU --> R[Reverse charge]
    SB -- outside EU --> O[Outside EU]
    SB -- no --> S
    K -- GoodsSent / Digital --> GB{Customer}
    GB -- business, valid EU VAT number --> R
    GB -- outside EU --> O
    GB -- EU consumer abroad --> T{Above threshold?}
    T -- yes --> C[Customer's country]
    T -- no --> S
```

## Consequences

*Positive.* The common case, a Dutch organiser selling tickets to its own event, charges Dutch VAT to everyone and
never reverse charges, which is what the law asks. Small sellers below the threshold charge their own VAT. The rule
works for forms, catalog products and shipping alike, because the supply kind travels with what is sold.

*Negative.* Every form and source gains one more setting; the default covers most forms, so editors rarely touch it.
The threshold is the seller's own statement: a wrong answer gives wrong VAT, and the bundle cannot detect it. The
table is a summary of EU law with exceptions it leaves out (restaurant and catering services, passenger transport,
services related to land, margin schemes); a seller whose sales fall under one needs a custom
`TaxRateResolverInterface`.

## Alternatives considered

- **Keep the customer's country for everything:** wrong for the most common sale, as shown above.
- **Always the seller's country:** wrong for goods sent and digital services above the threshold and for services
  to businesses abroad.
- **Count the threshold from the orders:** the bundle sees only its own orders, not the seller's other sales.
- **A venue country per form now:** needed for an event abroad, which also requires the seller to register in that
  country. No current host sells one; a `venueCountry` on the form can be added later without breaking stored data,
  because `Admission` then means "where the form says", defaulting to the seller's country.
- **Supply kind per price field:** a form selling a ticket and a shipped T-shirt needs two kinds, but a source line
  covers that, and one setting per form keeps the builder simple.

## Affected contexts

`Shared` (domain: `SupplyKind`), `Commerce` (resolver, `TaxQuestion`, shop settings, order lines, payment settings,
customer questions), `Form` (source option), and `Catalog` from 0.7.

## Enforcement

- `TaxDecisionMatrixTest` runs every row of the table above for a consumer and a business, inside the seller's
  country, in another EU country and outside the EU, below and above the threshold (`tests/Fixtures/tax-decisions.json`).
- `MySqlMigrationTest` covers the new columns.
- A functional test: an `Admission` form with a business customer from another EU country charges the seller's VAT
  and the invoice names no reverse charge.
- deptrac keeps `SupplyKind` in `Shared`, which depends on no context.
- A tax adviser reviews the table before this ADR is accepted; code review cannot check the law.
