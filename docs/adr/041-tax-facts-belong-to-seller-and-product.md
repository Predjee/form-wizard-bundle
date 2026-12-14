# ADR 041: Keep tax facts with the seller and the product, never with the form

## Status

Accepted (2026-12-14). Supersedes [ADR 027](027-vat-follows-the-place-of-supply.md) point 1 (a supply kind per form)
and point 5 (a form asks what its supply kind needs), and the per-form *Who buys?* and *Where are your customers?* of
[ADR 029](029-tax-regimes-around-a-neutral-core.md).

## Context

- Yiggle Hive serves two kinds of host with one package (ADR 023): a small organiser whose form takes money and
  charges no VAT, such as a walking event, and a shop that sells products to businesses and abroad.
- Since 0.6 a form's payment settings hold three tax questions: *What do visitors pay for?* (`supply_kind`), *Who
  buys?* (`buyers`) and *Where are your customers?* (`sales_region`). Since 0.6 they are hidden for a simple registration.
  Editors found the first one unclear, and a new form can no longer sell to businesses or abroad.
- Who buys and where they live are facts of the seller's business, the same for nearly every form. What is sold is a
  fact of each priced thing: a form selling a ticket and a download sells two kinds.
- The supply kind already travels per line: `SourceOption::$supplyKind`, `SourceLine::$supplyKind`, `TaxLine` and
  `OrderLine` carry it. The catalog (0.8) gives every product one.
- 0.7 makes the money contexts stable (ADR 038). A setting added later is additive; a setting removed later breaks
  hosts.

## Decision

1. **Three layers, each shown only to whom it concerns.**

   | Layer | Holds | Seen by |
   |---|---|---|
   | Form | prices, payment, the tax rate of a price | every editor; the rate only while the seller charges tax |
   | Seller (`ShopSettings`) | charges tax, who buys, where the customers are, the EU threshold, registrations outside the EU | the administrator, once |
   | Product (`SourceOption`, `SourceLine`, the catalog) | what is sold (`SupplyKind`), the tax category | whoever defines products |

2. **Who buys and where live in the shop settings.** `ShopSettings::getBuyers()` and `getSalesRegion()` hold the
   seller's answers. A form may differ: `PaymentSettings::getBuyers()` and `getSalesRegion()` are null while the form
   follows the shop. `Tax\Application\FormSales` answers both for a form; nothing else combines them.

3. **A form has no supply kind.** A line's kind is its product's, then the `supplyKind` key of its price field's
   config, then `SupplyKind::Admission`. The builder offers no supply kind; the config key exists for stored data
   and for hosts that write fields themselves.

4. **A form asks a VAT number for tax only where a kind it sells needs one.** `FormSales` also lists the kinds a
   form's prices and sources can sell, as `FormTaxCategories` lists their categories.

## Consequences

*Positive.* An organiser that charges no tax never sees a tax question. A seller answers who buys and where once,
and every new form follows. The catalog plugs in through the product layer without a new form setting.

*Negative.* Until the catalog, a form that sells an online event or a download to consumers abroad needs a host's
option source to say so. A stored non-admission kind from 0.6 moves into a price field's config, where no editor sees
it.

## Alternatives considered

- **A supply kind select per price field:** puts the product question in the form builder for every editor, and
  would have to stay once stable, while the catalog answers it per product.
- **Keep the supply kind per form:** cannot price a ticket and a download in one form, and editors did not
  understand it.
- **Who buys and where per form only:** asks the same answers on every form, and new forms lose them.

## Affected contexts

`Shared` (`SupplyKind`), `Payment` (`PaymentSettings`), `Ordering` (`ShopSettings`, shop setup check), `Tax`
(`FormSales`, `TaxQuoter`), `Pricing` (receipt lines).

## Enforcement

- `PaymentSettings` has no supply kind; `PublicApiTest` keeps the `@api` surface reviewed.
- `MySqlMigrationTest` converts a 0.6 database: every form's kind lands on its price fields and the shop holds the
  most common answers to who buys and where.
