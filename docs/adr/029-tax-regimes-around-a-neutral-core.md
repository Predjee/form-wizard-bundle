# ADR 029: Model tax as regimes around a neutral core, with EU VAT as one regime

## Status

Accepted (2026-12-10). Amends [ADR 021](021-shop-settings-and-tax-rates.md),
[ADR 026](026-tax-category-is-shared-rates-are-the-shops.md),
[ADR 027](027-vat-follows-the-place-of-supply.md) and
[ADR 028](028-vat-where-the-seller-is-registered-outside-the-eu.md): their rules stay, as the rules of the EU VAT
regime.

Amended (2026-12-10) while building it:

- The regimes live in the `Tax` context (`Tax\Application\Regime`), which the Commerce split created; the EU regime
  and its VIES adapter sit in `EuVat` namespaces that deptrac closes to everything else.
- Point 2: `TaxRegimeInterface` also reads a customer's tax id (`checkTaxId()`) and says whether one can change the tax
  (`taxIdChangesTax()`). Recording a paid quote and quoting only at payment are left to optional interfaces that
  arrive with the first regime backed by an external service; until then a regime records in a listener on
  `OrderPaidEvent`. Settings per regime stored as JSON wait for a second regime with settings: the EU questions stay
  typed shop settings, shown only for a seller under `eu_vat`.
- Point 8: the price field keys `vatRate` and `pricesExcludeVat` are renamed and the old keys no longer read
  ([ADR 030](030-target-architecture-before-1-0.md)): the migration converts stored forms.

## Context

Yiggle Hive is an open-source Sulu bundle. Sulu sites run in every country, so a seller can be anywhere. The tax
model of 0.6 is EU VAT throughout:

- `ShopSettings::changeCountry()` only accepts an EU member state; the bundled rates, the official rate check
  (TEDB), the VAT number check (VIES) and the OSS threshold are EU only.
- The `@api` types name EU concepts: `TaxScheme::OtherEuCountry`, `OutsideEu`, `RegisteredOutsideEu`,
  `SellerTaxProfileInterface::isAboveEuThreshold()`, `TaxQuestion::$sellerAboveEuThreshold`, `SalesRegion::EuropeanUnion`,
  `CustomerTaxProfile` with a VAT number and a `VatNumberCheck` against VIES.
- A decision has one country and one rate in basis points. US sales tax combines state, county and city rates per
  address (for example 8.875%, finer than a basis point); Canada adds GST and PST, India CGST and SGST.
- `TaxRateResolverInterface::decide()` answers per price line. External tax services (Stripe Tax, Avalara, TaxJar),
  the only practical source for US sales tax with its thousands of jurisdictions, quote a whole transaction and
  record it after payment.
- The admin and the receipt say *VAT*/*btw*; Australia, Canada and New Zealand call it GST, the US sales tax.

0.6 is not released. It marks the `@api` surface hosts build on, and the order lines it stores keep their tax
decision forever. Making the model neutral now changes names and values inside the unreleased 0.6 migration;
after the release it is a BC break and a second migration of stored orders.

## Decision

1. **A neutral core in `Shared\Domain\Tax`.** Everything outside a regime speaks these types only (`@api`):
   - `TaxJurisdiction`: an ISO 3166-1 country with an optional ISO 3166-2 subdivision (`US-CA`) and an optional local
     code a regime defines (a county or city).
   - `TaxScheme` gives the reason for the tax in neutral cases: `Origin` (the seller's jurisdiction), `Destination`
     (the customer's, where the seller is liable), `ReverseCharge` (the customer accounts for it), `ZeroRated`
     (taxable, at 0%, such as an export) and `Exempt` (an exempt price, or a seller who charges no tax).
     `other_eu_country` and `registered_non_eu` become `destination`, `domestic` `origin`, `outside_eu` `zero_rated`.
   - `TaxDecision` holds the category, the scheme, the jurisdiction, the rate in parts per million (`ratePpm`:
     21% is 210000, 8.875% is 88750), the tax name key of the regime (*VAT*, *GST*, *Sales tax*) and, when a regime
     combines taxes, its components (each a name key, jurisdiction and rate) for the breakdown.
   - `TaxCategory` and `SupplyKind` stay; their documentation stops assuming the EU.
2. **A regime decides.** `Commerce\Application\Tax\TaxRegimeInterface` (`@api`), registered with
   `#[AsTaxRegime(alias: '...')]` as payment providers are:
   - `supports(TaxJurisdiction $seller): bool` and a label;
   - `quote(TaxTransaction $transaction): TaxQuote`: all lines of one sale at once, each line answered with a
     `TaxDecision`. Built-in regimes decide per line inside it; an external service quotes the whole transaction;
   - `record(TaxQuote $quote, Order $order)`: called once the order is paid, a no-op for built-in regimes;
   - whether the form shows tax while the visitor fills it in or as *calculated at payment* until the last step: the
     regime decides, so an external service is not called on every change;
   - its own settings, built with `SettingsSectionBuilder` inside the shop settings' *Tax* section, stored as JSON
     per regime;
   - its customer questions: which address parts decide the tax and how a tax id is checked.
   `TaxRateResolverInterface` and `TaxQuestion` are removed; the EU regime keeps them as `@internal` classes.
3. **The seller is anywhere.** The shop settings take any ISO 3166-1 country and, where a regime needs it, a
   subdivision. `SellerTaxProfileInterface` keeps the home jurisdiction and whether the seller charges tax, and gains
   `registrations(): list<TaxJurisdiction>`: where else the seller is registered (ADR 028's countries, a US state
   with nexus). The regime is chosen by the seller's country from the regimes that support it.
4. **Built-in regimes.**
   - `own_rates` for every country: the seller enters their own rates per category, the seller's rate always
     applies (`Origin`), no cross-border rules. It is the default wherever no other regime supports the country.
   - `eu_vat` for sellers in an EU member state: ADR 021, 026, 027 and 028 unchanged, with the bundled EU rates,
     VIES, the OSS threshold, the rate check and the registrations outside the EU.
   - A seller who does not charge tax gets `Exempt` under any regime, as now.
   Other regimes (UK VAT, Swiss VAT, GST in Australia, Canada or New Zealand, US sales tax through an external
   service) are extensions, by a host or contributed to the bundle.
5. **The customer is described neutrally.** `CustomerTaxProfile` holds a `TaxAddress` (country, subdivision, postal
   code), whether they buy as a business, a tax id and a `TaxIdCheck` (`not_given`, `format_only`, `verified`,
   `not_registered`, `unavailable`). `FieldRole::VatNumber` becomes `TaxId`; the roles `BillingRegion` and
   `BillingPostalCode` join `BillingCountry`. `SalesRegion::EuropeanUnion` becomes `Abroad`: which countries count
   is the regime's decision, not the form's.
6. **Words come from the regime.** The admin, receipt, mails and invoice say *Tax* where no regime is involved and
   the regime's tax name where it is: *VAT 21%*, *GST 10%*, *Sales tax 8.875% (New York)*. EU-only questions and notes
   (reverse charge, threshold, VIES) only appear under `eu_vat`.
7. **Customers outside the EU under `eu_vat`.** The regime reads any billing country. Goods sent to a country outside
   the EU are an export at 0% (`ZeroRated`, art. 146; the seller keeps the proof). Digital services and online events
   carry the seller's VAT (`Origin`), unless the seller is registered in that country for digital services
   (ADR 028): a form only has the billing country, while EU law asks two non-contradictory proofs of a consumer's
   location for electronic services (Implementing Regulation 282/2011, art. 24b). Admission, goods collected and
   services follow ADR 027 unchanged.
8. **Price field settings say tax.** A price field stores `taxCategory` and `pricesExcludeTax`; `vatRate` and
   `pricesExcludeVat` are read until 2.0, like the 0.5 values of `vatRate`.
9. **Stored data.** The unreleased 0.6 migration stores the new scheme values, `tax_rate_ppm` instead of
   `tax_rate_basis_points`, a jurisdiction instead of a country, the regime and its settings on the shop settings,
   and `abroad` as sales region, with a guarded step for databases of an earlier 0.6 build (ADR 012).

```mermaid
flowchart LR
    F[Form / order lines] --> T[TaxTransaction<br/>seller, customer address,<br/>lines with category and supply kind]
    T --> R{Regime for the<br/>seller's country}
    R -- EU member state --> EU[eu_vat<br/>ADR 021, 026–028]
    R -- host or contributed --> X[uk_vat, au_gst,<br/>us_sales_tax via service, …]
    R -- otherwise --> O[own_rates]
    EU --> Q[TaxQuote: a TaxDecision per line]
    X --> Q
    O --> Q
    Q --> S[Receipt, order lines, invoice, webhooks]
```

## Consequences

*Positive.* A seller in any country gets correct tax for their own sales without configuration beyond their rates.
EU sellers keep every rule they have. A regime for another country is one tagged service with its own settings,
without touching the core, so contributors can add countries one at a time. External tax services fit the contract.

*Negative.* Larger than any ticket since the shop settings: names in the `@api`, stored values, webhook values, admin
and templates all change before 0.6.0, which moves the release. `own_rates` is only right for a seller who sells
where they are established; selling across borders outside the EU needs a regime the bundle does not ship. An
external service is called during checkout, so the regime decides whether the form shows tax live or at payment,
and its failure must not lose an order.

## Alternatives considered

- **Keep EU VAT as the core and add countries to it (ADR 028's path):** every country adds EU-shaped exceptions to
  one resolver, and the `@api` keeps EU names forever.
- **Only an external tax service:** costs every seller an account and a fee, and does not work offline or in tests.
- **Do it after 0.6.0:** hosts build on the EU-shaped `@api` and orders store EU values, so the change becomes a BC
  break with a data migration.
- **A rate per country only, no regimes:** cannot express reverse charge, thresholds, registrations or combined US
  rates.

## Affected contexts

`Shared` (domain: tax types), `Commerce` (regimes, shop settings, customer profile, orders, invoices, admin),
`Form` (field roles, receipt), `Mail` (labels), `Webhook` (payload values).

## Enforcement

- deptrac: nothing outside `Commerce\...\Tax\Regime\EuVat` uses VIES, the EU threshold or `EuMemberStates`.
- `PublicApiTest`: no `@api` type or method name contains `Eu` or `Vat`.
- `TaxDecisionMatrixTest` runs per regime; its EU cases stay the cases of ADR 027 and 028.
- A functional test per built-in regime: a seller outside the EU under `own_rates`, and an EU seller under `eu_vat`.
- `MySqlMigrationTest` covers the changed columns and values.
