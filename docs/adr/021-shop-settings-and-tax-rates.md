# ADR 021: Settle each commerce setting on one level, and let administrators keep tax rates current

## Status

Accepted (2026-12-04). Amends [ADR 019](019-order-in-core-shop-in-bridge-product-in-pim.md) on tax rates, tax
categories and business details. Amended (2026-12-09): a weekly check against the official rates, see
[Amendment](#amendment-checking-the-official-rates). Amended by [ADR 029](029-tax-regimes-around-a-neutral-core.md): its rules are those of the EU VAT regime, around a neutral core.

## Context

ADR 019 puts tax in the bundle: a category on the price field, a decision stored per order line, and rates as data
bundled per EU country, "maintained by bundle releases and overridable by developers; administrators never type a
rate". Working out the tax decisions showed three gaps.

- **A rate change needs a release and a deploy.** Member states change rates on a date, sometimes with a few months'
  notice. With bundled data only, an organiser waits for a bundle release and for a developer to update the site;
  a YAML override still needs a developer and a deploy. The organiser is the one who is liable for charging the
  right rate.
- **There is no seller VAT status.** A small business under a small-business scheme (the Dutch KOR) or a VAT-exempt
  association charges no VAT at all. Today that can only be expressed by setting *No VAT* on every price field.
- **Settings have no home.** Commerce settings are spread over YAML (enabled, provider keys), the planned *Business
  details* screen, the form's *Payment* tab and the price field, without a rule for which level decides what. New
  settings land wherever the change at hand happens to be.
- **Four categories are too coarse for other member states.** Several countries have two reduced rates (Belgium 6%
  and 12%, France 5.5% and 10%, Ireland 9% and 13.5%). With one *reduced* category a seller in such a country cannot
  express its own second rate.

## Decision

1. **Each setting has one level.**

   | Level | Who | Where | Holds |
   |---|---|---|---|
   | Installation | developer | `yiggle_form_wizard.commerce.*` | Commerce on or off, payment provider credentials, replaced services |
   | Shop | administrator with the payment permission | *Shop settings* / *Winkelinstellingen* under *Forms* | Business details, VAT status, tax rates, invoice numbering |
   | Form | editor | the form's *Payment* tab | Fixed amount, payment provider, who buys and where |
   | Field | editor | the price field | Price, tax category, whether the entered price includes VAT |

   Anything an administrator decides is never YAML. A developer setting is never shown as an admin input.

2. **Rates are bundled defaults plus administrator entries.**
   - The bundle ships rate data per EU country and category, each with a `since` date and a source. Releases keep it
     current, as ADR 019 says.
   - Administrators add a rate with a start date in *Shop settings* (`hive_tax_rates`: country, category, rate in basis
     points, start date, who added it). They can enter a change before it takes effect.
   - For a given country, category and date the entry with the latest start date on or before that date applies. When
     a bundled and an administrator entry start on the same date, the administrator's wins. A newer bundled entry
     (a later law) therefore applies without anyone acting, and an administrator can correct or anticipate any rate
     without a release.
   - An entry that has taken effect is never edited or deleted; a correction is a new entry. Orders keep the decision
     stored on their lines, so no entry changes what a customer paid.
   - The setup check names, in one sentence, a bundled change the administrator has overridden or a bundled change
     coming within 60 days.

3. **The seller has a VAT status** in *Shop settings*: *I charge VAT* (default) or *I do not charge VAT* (small-business
   scheme or exempt organisation). Without VAT every line gets the scheme `exempt` at 0, whatever the field's category.

4. **Tax categories are `standard`, `reduced`, `reduced_2`, `zero` and `exempt`.** `reduced_2` is the second reduced
   rate; the price field only offers it when the seller's country has one. The administrator sees
   "Standard VAT (21%)", never the category name.

5. **The resolver stays the developer's extension point.** `TaxRateResolverInterface` (`@api`, implement kind) decides
   from category, the seller's tax profile, the customer's country and type, and the date. The default reads the
   combined table of point 2. A developer who needs other rules replaces the resolver; there is no YAML rate override.

## Consequences

*Positive.* An organiser follows a rate change on the day it is announced, without a developer. A small business or
association turns VAT off once instead of on every field. New commerce settings have an obvious place.

*Negative.* Commerce gains a table and an admin section that must be built and secured. An administrator can enter a
wrong rate; the setup check and the "set by you" marker make that visible, but the bundle cannot prevent it, and the
user documentation says the administrator stays responsible. The resolver must merge two sources per lookup, cached per
request.

## Alternatives considered

- **Bundled data only (ADR 019 as written):** a rate change waits for a release and a deploy.
- **A YAML override for rates:** still needs a developer and a deploy, and puts an administrator's decision in YAML.
- **A rate typed on each price field:** every field must be edited on a rate change, and a rate per field cannot follow
  the customer's country.
- **Product kinds (books, food, lodging) mapped to rates per country:** correct across all member states, but a long list
  to maintain and explain. `reduced_2` plus editable rates covers the seller's own country exactly; product kinds can be
  added as categories later without breaking the field configuration.

## Affected contexts

`Commerce` (tax rates, seller tax profile, resolver, *Shop settings*), `Form` (tax category on the price field and its
admin labels through a port with a neutral default).

## Enforcement

- `TaxDecisionMatrixTest` runs `tests/Fixtures/tax-decisions.json`, including administrator entries, same-date
  precedence and a seller without VAT.
- A functional test refuses to edit or delete a rate entry that has taken effect.
- `deptrac.php` keeps rates and the resolver in `Commerce`; `Form` reads labels through its port.
- Code review keeps administrator decisions out of `config/definition.php`; no tool can tell who decides a setting.

## Amendment: checking the official rates

*Accepted (2026-12-09).*

**Context.** Bundled rates reach a site only through an update, so a host that does not update keeps charging an old
rate without knowing it. The European Commission publishes the rates of every member state in the *Taxes in Europe
Database* (TEDB) and offers them as a SOAP service, `VatRetrievalService`, operation `RetrieveVatRates`
(service specification v1.10, 2023): no authentication, member states and a date range in, per rate its member
state, `type` (`STANDARD` or `REDUCED`), rate type (`DEFAULT`, `REDUCED_RATE`, `SUPER_REDUCED_RATE`, `PARKING_RATE`,
`NOT_APPLICABLE`, `OUT_OF_SCOPE`, `EXEMPTED`), value, the date it applies from, and optionally a category such as
`BOOKS`, `REGION` or `TEMPORARY` out. A range reaching into the future returns announced changes.

Its limits decide how the bundle may use it:

- The Commission states the database is not a legal reference. Independent checks found historical errors (Greece's
  standard rate before June 2016, duplicate German standard entries for 2020 with an import rate next to the real
  one, reduced rates for e-books with placeholder dates) and missing entries.
- Reduced rates are listed per product category, not as "the country's first and second reduced rate" that
  `reduced` and `reduced_2` mean here. Mapping them is a judgement.
- No terms of use or rate limits are published for the service.

**Decision.**

1. **A finding, never a rate.** `hive:tax-rates:check` reads the official rates and stores what differs from the
   bundled rates and administrators' entries as findings (`hive_tax_rate_findings`). Nothing it reads is charged
   until an administrator adds it as a rate in *Shop settings*, logged and alerted as any rate change.
2. **Standard rates are compared exactly.** For every member state the `STANDARD`/`DEFAULT` rate applying today and
   every announced change are compared with the schedule of `standard`. Several standard entries on one date are a
   finding of their own ("the official data is ambiguous"), never a guess.
3. **Reduced rates are compared as a set.** The `REDUCED_RATE` values of a member state, without the categories
   `REGION`, `TEMPORARY`, `PARKING` and `SUPER_TEMPORARY`, are the official reduced rates. A `reduced` or `reduced_2`
   rate in force or announced that is not among them is a finding that names the official values; the administrator
   decides which one applies. *Add this rate* is offered only for standard rates.
4. **Off by default, and one source behind a port.** The check runs weekly through Symfony Scheduler when
   `yiggle_hive.commerce.tax_rate_check.enabled` is true, and works from cron without the Scheduler. The source is
   `OfficialTaxRateSourceInterface` (`@api`); the default implementation posts the SOAP envelope with Symfony
   HttpClient and reads the answer with DOM, so `ext-soap` is not required. Timeout five seconds, at most one request
   per member state per run.
5. **A failed check changes nothing.** A source that is down, slow or answers something unexpected is logged and shown
   on the *Processing* dashboard; existing findings stay as they were.

**Consequences.** A host that does not update still learns of a rate change in time, and nothing reaches an invoice
without an administrator. Reduced rates stay a judgement the administrator makes, with the official values in front of
them. The check depends on a service without published terms; if it changes or disappears, the port lets a host plug
in another source and the bundled rates keep working.

**Alternatives considered.**

- *Apply official rates automatically:* known errors in the source would reach invoices that cannot be undone.
- *A commercial rate API:* adds a contract and costs for every host for data the Commission publishes for free.
- *Map reduced rates by product category:* needs a category per price, which ADR 021 rejected for editors.

