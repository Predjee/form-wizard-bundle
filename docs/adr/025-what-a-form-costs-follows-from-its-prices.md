# ADR 025: Derive whether a form costs money from its prices, and ask only how visitors pay

## Status

Accepted (2026-12-09). Amends [ADR 021](021-shop-settings-and-tax-rates.md) §1 on what the form level holds. No invoices
for offline forms (§2) superseded by [ADR 042](042-money-received-by-hand-pays-the-order.md).

## Context

Whether a form costs money is stored twice today, and the two can disagree.

- **The prices.** An editor puts a price field or a fixed amount on a form. `PriceCalculator::getReceipt()` totals
  them whatever the *Payment* tab says. The total is stored on the submission and shown in the inbox, the CSV export,
  the webhook payload and, when switched on, the cost overview in mails.
- **The switch.** *Do visitors pay?* (`PaymentSettings::$paymentMode`) decides whether money is collected online.
  Its default is `PaymentMode::None`, labelled *No, the form is free*.

A form with prices and `None` is therefore "free" on the *Payment* tab, yet it shows prices to visitors and totals to
the organiser. That is a common case, not an edge case: a volunteer organisation that charges € 3 per walker,
paid in cash at the start, has exactly this setup. Because "costs money" and "collects online" are one switch,
every rule that hangs off the switch has to guess which of the two it means. During the 0.6 release check this
produced warnings about business details, VAT rates and invoices on forms that never send an invoice.

There are also two facts in the code:

- `PaymentMode::Afterward` exists, but nothing offers it and nothing reads it. The *Payment* tab only offers
  `None` and `Required`.
- Invoices go out *on payment* (`InvoiceMode::OnPayment`). Nothing triggers that without an online payment.

`PaymentMode` became `@api` in 0.6.0, which is not released yet, so its cases can still change without a BC break
against a released version.

## Decision

1. **A form costs money when it has a price.** That means a price field (a handler implementing
   `PriceAwareFieldTypeHandlerInterface`, also inside a repeating group), a base price on a question, order lines
   from its kind, or a fixed amount above zero. `Form\Application\Pricing\FormPrices::onFields()` answers for the
   questions; `WizardDefinitionValidator` uses it instead of its own scan. `Commerce\Application\Payment\FormCharges`
   adds the fixed amount and order lines and answers both questions of §4. The core reads them through
   `CommerceFeature::costsMoney()` and `collectsPayment()`, which answer false without commerce. Nothing is stored
   and there is no switch.

2. **The *Payment* tab asks only how visitors pay.** `PaymentMode` gets two cases:

   | Case | Label (EN / NL) | Behaviour |
   |---|---|---|
   | `Offline` (default) | *Themselves, in cash or by bank transfer* / *Zelf, contant of met een overboeking* | Prices, total, cost overview and `{{total}}` in mails. The submission completes at once (`DirectCompletionGate`). No payment provider, payment texts, payment mails or invoices. |
   | `Online` | *Online, when they send the form* / *Online, bij het versturen* | As today's `Required`: `PaymentCompletionGate` holds the submission until the payment completes. |

   `None`, `Afterward` and `Required` are removed.

3. **A form without prices shows no payment questions.** The *Payment* tab shows the fixed amount and the sentence
   *This form costs nothing. Give a field a price or fill in a fixed amount to let visitors pay.* Every other part
   of the tab appears once the form costs money. The tab reads `pricedFields` from the server and adds a fixed
   amount typed on the page (`PaymentConditions`).

4. **Every commerce rule asks one of two questions.**

   | Question | Answer | Used by |
   |---|---|---|
   | Does the form cost money? | `FormCharges::costsMoney()` | Currency, *Show an overview of the costs*, *Customers*, discount codes, VAT rate warnings (`ShopSetupCheck`), missing VAT number or country field (`PaymentWarnings`), the amount columns of the export |
   | Does it collect online? | `FormCharges::collectsOnline()`: costs money and `PaymentMode::Online` | `CommerceFeature::collectsPayment()`, `PaymentCompletionGate::holds()`, payment provider, *Texts while paying*, *Payment mails*, *Invoices*, the provider warning, the payment status export column |

   Invoices go out on an online payment only, so the business details warning (`ShopSetupIssue::MISSING_DETAILS`)
   only concerns online forms that send invoices.

5. **An online form cannot be in a state visitors cannot finish.** After all sections of a save are written,
   `FormSettingsSections::write()` asks every `Form\Application\Publishing\PublishBlockerInterface` about the saved
   state, so settings of several tabs in one save count together. `Commerce` implements it with
   `OnlinePaymentPublishBlocker`: a form paid online whose provider is missing or not enabled cannot go online
   (error at *Status*), and an online form cannot switch to that state (error at *Pay through*). A form that was
   already in it keeps its other settings saveable. An offline form never blocks: it needs nothing to work.

6. **Stored values move in the unreleased 0.6 migration** (ADR 012). `payment_mode` `none` becomes `offline`, and
   `required` and `afterward` become `online`. A form keeps exactly what it did: a free form stays free because it
   has no prices, and a form with prices and `none` keeps showing them.

## Consequences

**Positive**

- No setting can contradict the form. Adding a price makes the form cost money and removing it makes the form free.
- A volunteer organisation that collects in cash or by transfer has nothing to set up: no provider, no shop
  settings, no warnings.
- Each layer appears only when the one below it is chosen: prices, then online, then invoices.
- Rules no longer guess. Each asks one of the two questions above, and tests can pin them down.

**Negative**

- `PaymentMode` changes cases. Host code that compares against `PaymentMode::None` or `Required` must move to
  `Offline` or `Online`; UPGRADE.md lists it. That code exists for 0.6 release candidates only.
- `costsMoney` reads the form's questions each time it is asked. That is a walk over objects already loaded, so it
  has no memo; order line sources are only asked whether they serve the form's kind, never for lines.
- Offline payment status is not tracked. Marking an offline submission paid in the inbox is a separate decision.

## Alternatives considered

- **A separate switch "does this form cost money?"** It is a second source of truth next to the prices, so it can
  disagree with them, and that disagreement is the bug this ADR removes.
- **Price fields only while payment is on.** The editor would have to switch payment on before adding "€ 3 per
  walker". Cash and transfer forms would also lose their totals, or they would need online payment they do not want.
- **Keep `None` and add `Offline` next to it.** With prices on the form, `None` and `Offline` behave the same, and
  without prices the tab shows no choice at all. Three cards for two behaviours.
- **Keep `Afterward` for a later "pay after sending" flow.** Nothing implements it. It can return as a case with
  behaviour when someone builds that flow.

## Affected contexts

`Form` (Application: `FormPrices`, `CommerceFeature`, `PublishBlockerInterface`, `FormSettingsSections`), `Commerce`
(Domain: `PaymentMode`; Application: `FormCharges`, `OnlinePaymentPublishBlocker`, `ShopSetupCheck`,
`PaymentCompletionGate`, `FormPaymentProfile`; Infrastructure: the *Payment* tab sections and overview warnings),
`Submission` (export amounts follow `costsMoney`, the status column `collectsPayment`).

## Enforcement

- `FormChargesTest` covers every price source and both questions; the node tests of the *Payment* tab cover the
  same rules while typing; `SettingsFormMetadataParityTest` pins the visibility conditions of the tab.
- A functional test shows that a form with prices and `Offline` completes without a payment and without warnings,
  and that an `Online` form without a provider cannot go online.
- `MySqlMigrationTest` covers the `payment_mode` move.
- deptrac keeps `FormPrices` and `PublishBlockerInterface` in `Form` with no dependency on `Commerce` (ADR 009).
