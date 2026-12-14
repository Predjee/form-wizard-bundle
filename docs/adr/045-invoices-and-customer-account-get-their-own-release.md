# ADR 045: Give invoices and the customer account a release of their own

## Status

Accepted (2026-12-14). Supersedes point 5 of [ADR 038](038-release-based-contracts.md) (which context group becomes
stable in which release).

## Context

ADR 038 planned 0.8 Catalog, 0.9 Shop, 0.10 CRM and then 1.0. Two parts of a working shop were missing from that plan:

- **Invoices.** The bundle issues invoices since 0.6, in one fixed layout without logo, colours or footer, and only as
  a PDF. Sellers need their own look, and business customers increasingly expect a structured e-invoice over Peppol
  (mandatory for B2B in Belgium since 2026, EU-wide later). Both need a layout model, a block extension point, a
  Peppol access point and a security review: too much for the 0.7 release candidate, which makes the money contexts
  stable as they are.
- **A customer account.** Customers of a shop, and of forms that take money, expect a place to see their orders,
  registrations, invoices and payments, change their details and download their data. Nothing in the plan gives
  them one.

An invoice that is issued is final: data it does not store at issue can never be added. So whatever a later
e-invoice needs from an invoice is stored from 0.7 on, even though the e-invoice itself comes later.

## Decision

1. **The release order becomes:**

   | Release | Becomes stable | Contexts |
   |---------|----------------|----------|
   | 0.6 | Forms | `Shared`, `Form`, `Submission`, `Upload`, `Notification`, `Processing` |
   | 0.7 | Money for forms | `Pricing`, `Discount`, `Tax`, `Payment`, `Ordering` |
   | 0.8 | Invoices | invoice layouts and e-invoicing; the context is decided in the definitions of 0.8 |
   | 0.9 | Catalog | `Catalog` |
   | 0.10 | Shop | `Shop` |
   | 0.11 | CRM | `Crm` |
   | 0.12 | Customer account | `Account` |
   | 1.0 | Everything frozen | all; the BC check covers every `@api` type |

2. **0.7 stores what an e-invoice needs.** The invoice snapshot holds the data EN 16931 requires (structured
   addresses, tax category per line with the exemption reason, payment terms, buyer reference, electronic addresses);
   rendering stays as it is.
3. **Invoices in 0.8:** a business customer reachable over Peppol gets the structured invoice there; every other
   customer gets the PDF. A PDF next to a Peppol invoice is marked as a copy. The PDF layout is built from zones and
   blocks an editor places, never free positions; the blocks a tax invoice requires cannot be removed. An issued
   invoice keeps the layout version it was issued with.
4. **The customer account follows the CRM**, so the person who logs in is the CRM contact, not a second customer
   model. Shop checkout works without an account until then.

## Consequences

*Positive.* Invoices get the same definitions-first treatment as Catalog and Shop; a shop ships with a place for its
customers; invoices issued from 0.7 on can later be sent as e-invoices.

*Negative.* Catalog, Shop and CRM each move one release later, and 1.0 moves two releases out. A shop on 0.10 and
0.11 runs without customer accounts.

## Alternatives considered

- **E-invoicing in 0.7.** Peppol needs an access point and a contract per installation; researching and reviewing it
  would hold up the release candidate the avondvierdaagse waits for.
- **Invoices with the Shop.** Forms that take money issue invoices today; their sellers should not wait for the shop.
- **Customer account before the CRM.** Would introduce a customer identity the CRM then has to merge with.
- **Customer account after 1.0.** A shop without an account area is not complete enough to freeze.

## Affected contexts

`Ordering` (invoices), the future invoice context, `Catalog`, `Shop`, `Crm`, `Account`.

## Enforcement

The release order is followed through the roadmap in `docs/tickets/README.md` and `AGENTS.md`; `PublicApiTest`
keeps the stability rules of ADR 038, which are unchanged. Point 2 is checked by the invoice tests of 0.7.
