# Payments

> **Who is this for:** editors whose forms cost money.
> **What you will know:** how prices, payments, VAT and discount codes work on a form.

Prices, payments, discount codes and VAT show once `commerce.enabled` is on (see
[User guide](README.md#money-for-forms)).

A form costs money as soon as it has a price: a question with a price, or a fixed amount on the **Payment** tab. There
is no switch to turn this on or off; remove the prices and the form is free again. The total is the fixed amount plus
the prices of the visible questions. Payment settings have their own **Payment** tab on the form, next to *Emails*; it
is only there when payments are installed and you may edit forms. It is one page with a list on the left, like
*Settings*. A form without prices shows only the fixed amount and the sentence *This form costs nothing*.

With prices the tab asks **How do visitors pay?**:

- **Themselves, in cash or by bank transfer.** Visitors see the prices and the total, the submission
  completes at once and the inbox, export and mails show the amount. Nothing else needs setting up: no way of paying
  and no shop settings. Put `{{total}}` and your bank account in the confirmation mail to tell visitors what to
  transfer. Once the money is in, mark it as paid in the inbox (see [below](#payments-in-cash-or-by-transfer));
  *Invoices* appears here too when the site sends invoices.
- **Online, when they send the form.** Visitors pay through a payment provider before the submission completes.
  *Pay through*, *Texts while paying* and *Payment mails* appear, and *Invoices* when the site sends invoices
  (`commerce.invoices.enabled`). The form can only go online once the
  chosen way of paying is ready; *Payment* is marked *Needs attention* until then.

A form whose payment settings were never saved pays **online** through the site's payment provider when exactly one is
set up, such as Mollie, and **themselves** otherwise. Once the settings are saved the form keeps its choice, also when
a provider is added later; forms saved before 0.7 keep *themselves* until you change it.

*Customers* is marked *Needs attention* while the form lacks the VAT number or country field your answers need.

- **Payment:** the fixed amount on top of the question prices (leave it empty when only the questions have a price),
  *How do visitors pay?*, and with online payment *Pay through* (Mollie, or *Test payment* in debug mode). Below it
  the currency and *Show an overview of the costs*, the running receipt visitors see while filling in the form.
- **Texts while paying:** the title and message shown while a payment is processed and after it failed. Empty texts
  use standard texts.
- **Customers:** whether the form sells to the customers of the [shop settings](shop-settings.md#tax) or to its own
  (*Who buys?* and *Where are your customers?*). Only shown while you charge tax; see
  [What is sold, who buys and where](#what-is-sold-who-buys-and-where).
- **Payment mails:** the mail when a payment failed and the reminder, see [Payment mails](#payment-mails).
- **Discount codes:** *Show a discount code field* and a *Manage discount codes* button to the list of codes.

## Prices, VAT and currency

While you charge tax (see [Shop settings](shop-settings.md)), every price field has a **Tax rate**: *Standard rate (21%)*, *Reduced rate (9%)*, *Zero rate (0%)* or *No tax (exempt)*,
and *Prices are entered excluding tax*. *Second reduced rate* is offered once your country or your shop settings give it a
rate (see [Shop settings](shop-settings.md#tax-rates)). You pick the rate type, not the percentage: the percentages shown are the current rates of the seller's country, and the bundle
applies the rate in force on the day of the order. When a rate changes by law, existing price fields follow it on that
date without editing them; orders placed earlier keep the VAT they were placed with.

The bundle ships the EU rates and keeps them current in its releases; your country and whether you charge VAT are set
in the [Shop settings](shop-settings.md). You stay responsible for charging the right VAT: check the rates the
dropdown shows.

With rates set, the order summary and the confirmation mail show each customer the prices the way they expect them:

- **A consumer** sees the prices and the total they pay, with one small line under the total per rate: "Including
  € 2.10 VAT (21%)". There is no subtotal excluding VAT.
- **A business** sees the subtotal excluding VAT, the VAT per rate, the reverse-charge note where it applies, and the
  total.

A form for *Consumers only* always shows the consumer view, a form for *Businesses only* the business view. A form
for *Consumers and businesses* follows the customer: once they fill in a company name or a valid VAT number the
summary switches to the business view while they fill in the form. Only the way the amounts are shown changes, never
the amounts. Invoices always show the full breakdown.

Prices are entered including tax by default. A form for consumers only keeps *Prices are entered excluding tax* under
*Advanced* in the field's settings.

VAT is calculated per receipt line and rounded half up to whole minor units. The **currency** is set per form (EUR by
default).

## What is sold, who buys and where

Three facts decide which VAT each customer pays. None of them is a question on a form you build:

- **What is sold** belongs to each price. A price on a form is a ticket or place at an event or activity. Products,
  downloads, memberships and online events come with their own kind from a product list a developer connects
  ([option sources](../developer/extending/option-sources.md), and the catalogue from 0.8). It decides whose VAT a
  customer from another country pays:

  | What is sold | A consumer from another country pays | A business from another EU country with a VAT number pays |
  |---|---|---|
  | A ticket or place, products they collect | your VAT | your VAT |
  | An event attended online | their country's VAT, always | no VAT, the business accounts for it |
  | A membership, fee or other service | your VAT | no VAT, the business accounts for it (reverse charge) |
  | Products we send, something digital | your VAT, or their country's VAT once you are above the EU threshold | no VAT, the business accounts for it |

  This table is for a seller in the EU. For a customer outside the EU, products you send are an export at 0%; something
  digital and an online event carry your VAT, unless you are registered for VAT in the customer's country, which then
  charges its own VAT on something digital. A seller outside the EU charges their own rate to every customer. A live event
  people follow online is an online event; a recording they watch later is something digital.
- **Who buys?** and **Where are your customers?** are answered once in the [Shop settings](shop-settings.md#tax), and
  every form follows them. A form that sells to other customers chooses *Different for this form* under **Customers**
  on its **Payment** tab and answers both there. Neither shows while you charge no tax.
  - **Who buys?** *Consumers only* (the default), *Consumers and businesses* or *Businesses only*. With businesses, add a
    text field *Used for* the *Tax number* where it can change the tax (in the EU: a service, products you send,
    something digital, an online event), and one for the *Company name* if you need it. Where a tax number changes
    nothing for what the form sells, a note says so; ask it only when businesses want it on their invoice. With
    *Consumers and businesses*, a customer who fills in a company name or a tax number your country's rules recognise
    buys as a business.
  - **Where are your customers?** *Only in my own country* (the default) or *Also abroad*. With the second, add a
    *Country* field *Used for* the *Billing country*, and where taxes differ per state or province fields for the
    *Billing state or province* and *Billing postal code*; the table above shows what the country changes. A note
    beside the question says what customers outside your rules' reach pay.

**What stays yours to do.** 0% for products sent to a business in another EU country or outside the EU needs proof
that they left the country, and sales to EU businesses go in your recapitulative statement (ICP); the bundle keeps no
such proof. Many membership fees are exempt: set their price field to *No tax (exempt)*.

**No tax advice.** These rules follow the text of the EU VAT Directive, as the maintainers read it; no tax adviser
reviewed them, and you stay responsible for the VAT you charge. Each rule and its source is listed in
[ADR 027](../adr/027-vat-follows-the-place-of-supply.md); where each fact is set is [ADR 041](../adr/041-tax-facts-belong-to-seller-and-product.md). Found a mistake? Please report it.

These rules cover what most forms sell. Admission to an event abroad, catering, passenger transport, services
related to land and margin schemes follow other rules; ask your accountant, and a developer can replace the rules
(see [Tax](../developer/extending/tax.md)). Sales outside the EU can owe VAT there, for example digital services to
consumers in the United Kingdom, Norway or Switzerland; the bundle charges it for something digital once you say you
are registered there, and never registers you. The form only knows a billing country, which EU law does not accept as
the only proof of where a consumer of something digital is; that is why a customer outside the EU pays your VAT on it
unless you are registered in their country.

The *Overview* tab warns when an answer needs a field the form does not have, for example "You sell to businesses, but
the form has no tax number field." The receipt shows the effect while the visitor fills in the form, but the server
decides when the order is placed, and the order keeps the country and business details the VAT was based on.

In the EU, a VAT number only leads to a reverse charge when it is in the right format, was issued by the customer's billing
country and what is sold allows one. To also check it in the EU VAT register, turn on the check in the shop settings, see
[Checking customers' VAT numbers](shop-settings.md#checking-customers-vat-numbers).

## Discount codes

Manage codes under *Yiggle Hive > Discount codes*. The list holds single codes and series of codes together,
newest first; searching for a code also finds the series it belongs to. **Add** first asks *One code for everyone* or
*A personal code per person* (a series, below). A single code has an amount or percentage (two cards to choose from),
from/until, a maximum number of uses and optionally only certain forms; the form picker only offers forms you may
edit. Switch on **Show a discount code field** on the form's *Payment* tab to add
the field to its last step. The discount is its own line on the receipt; the total never goes below zero. Unknown, expired and used-up
codes all get the same message. A use counts when the submission is paid or completed without payment.

### Series of codes

To give everyone their own code, for example each of 200 members, add *A personal code per person* under *Discount
codes* instead of 200 codes by hand. A series holds what all its codes share: a name only you see, the
discount, from/until, *Active* and optionally only certain forms. Choose the **Number of codes** (at most 10 000 per
save), optionally what the **Codes start with** (for example `SPRING-`) and the **Characters after the start** (9 to 20).
Saving makes the codes, each usable once. They use letters and digits that cannot be mistaken for each other (no 0/O or
1/I/L) and are long enough that guessing one is hopeless within the limit on wrong attempts.

- Changing the discount, the dates, the forms or *Active* of the series changes all its codes. A code already used keeps
  the discount the registration got.
- **Add codes** on the series makes more codes in the same style when you save.
- In the list a series is one row that says how many codes there are, how many are used and how many are left. The *Codes* tab
  lists every code: used or not and the registration it was used on. Open a code to switch only that code off, or to go
  to the registrations of the form it was used on.
- **Download codes** gives a spreadsheet with the code, whether it is used and where, ready for a mail merge.
- Deleting a series deletes its codes; registrations keep their discount.

The same permission as for discount codes covers series; there is nothing extra to set up.

A code that can be used once (maximum number of uses 1) is held for the visitor while their payment is open, the same
time a place on a full form is held (`capacity.reservation_minutes`). Another visitor trying the same code meanwhile gets
the same message as for an unknown code. When the payment fails, is cancelled or expires, the code is free again. A
shared code with a larger maximum is counted when paid; two visitors paying for its last use at the same moment both keep
the discount.

If a code stops working between entering it and finishing the form (it expired, was switched off or another visitor
used it), the visitor sees the message on the last step instead of paying the full price unnoticed.

## Payments in cash or by transfer

On a form paid in cash or by transfer the bundle cannot see the money come in, so an editor says so. Until then the
order counts as *not yet paid*: the inbox lists it under the view **Not yet paid** and, on a form that follows up its
submissions, under **To do**, also when the person is marked as handled.

- **Mark as paid…** in the payment block of the person (needs `EDIT` on the submissions) asks for the day the money
  came in: today unless you pick another, from the day of the order up to today. The dialog says what follows. Marking
  twice changes nothing.
- When the form sends invoices (*Send an invoice?* on the *Payment* tab), marking makes the invoice, and *Mail the
  invoice to the customer* (on by default) sends the confirmation again with the link to it.
- **Undo "paid"** takes it back, for a payment marked by mistake. Once an invoice is made, it cannot be undone.
- The export of such a form has a **Paid on** column; the activity log records who marked or undid a payment.

## What happens to a payment

```mermaid
stateDiagram-v2
    [*] --> open: visitor goes to the payment page
    open --> pending: bank is processing
    open --> completed: paid
    pending --> completed: paid
    open --> cancelled: visitor cancels
    open --> failed
    open --> expired: not paid in time
    cancelled --> open: Retry payment
    failed --> open: Retry payment
    expired --> open: Retry payment
    completed --> refunded: full refund
    completed --> charged_back: bank takes it back
    refunded --> charged_back: bank takes it back
    completed --> [*]
    refunded --> [*]
    charged_back --> [*]
```

| Status | The visitor sees | What happens |
|--------|------------------|--------------|
| `open`, `pending` | *Processing* screen; refreshing checks again | The submission waits. |
| `completed` | Success screen | Submission completed, confirmation sent, webhooks fired. |
| `cancelled`, `failed`, `expired` | Failure screen with **Retry payment** | The same submission gets a new payment attempt. |
| `refunded` | Refund message | Only full refunds; a partial refund keeps `completed`. |
| `charged_back` | Success screen | The customer's bank took the money back (a chargeback). The order becomes *Charged back*, the person shows under *To do* again; the customer gets no mail. |

The bundle never trusts the browser: it asks the provider for the status. Every attempt stays visible in the
submission's history.

## Payment mails

The customer gets the confirmation after a successful payment. Under **Payment mails** on the *Payment* tab you can also
switch on a mail when a payment failed or was cancelled, and a reminder when it is still open after a number of hours
(24 by default). Both contain a **Pay now** button that opens a page, valid for 14 days, where the customer starts a new
payment for the same registration. Every mail is sent at most once per registration.
