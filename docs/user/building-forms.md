# Building forms

> **Who is this for:** editors building forms in the Sulu admin.
> **What you will know:** how to set up steps, fields, conditions, mails, payments and webhooks, and how a visitor moves through the form.

Forms live under *Yiggle Hive > Forms*. A form has steps, a step has fields, and every finished form becomes a
submission:

```mermaid
flowchart LR
    Form --> Step --> Field
    Form --> Mail[Mails]
    Form --> Webhook[Webhooks]
    Field -. answers .-> Submission
```

## Creating a form

*Add* asks only for the title. After saving, the form opens on *Steps & fields*, the tab you open first for every
existing form as well. The tabs follow the work: steps and fields, settings, mails, webhooks and submissions.

## Form settings

The *Settings* tab holds what applies to the whole form, grouped by task, as one page. The list on the left names
every part with a sentence on how it stands, marks parts you changed or that have an error, and jumps to a part when
you click it. The bar at the bottom says how many parts changed; its *Save* is only on while something changed, *Undo
changes* goes back to what was saved, and a refused save
marks the field and its part and puts the cursor in it. Some settings say what they will do beside the field, such
as keeping answers forever or a closing date that has passed. Without edit permission the page only reads.

- **General:** title, **status** (*Draft* or *Online*) and **language**. A new form starts as a draft and can only go
  online once it has a question. A draft form shows nothing on the website and accepts no submissions; submissions stay. A form has one language: everything you type is stored once, not per Sulu
  locale, and mails sent in the background use that language. For a site in two languages, create one form per
  language. Why: [ADR 001](../adr/001-one-language-per-form.md).
- **Registering:** *Limit the number of registrations* and *Close the form on a date*, each a switch that shows its
  value when you turn it on (the maximum says how many places are taken), and the *Message when full or closed*
  once either is on, see
  [Capacity](#capacity-and-closing-date).
- **After sending:** the success screen (title and message), *Send people to another page after sending* with the page
  to go to, and whether visitors see a summary. Empty texts use standard texts.
- A switch that is on needs its value: saving *Limit the number of registrations* without a maximum tells you what to
  fill in. Turning a switch off removes its value when you save.
- **Privacy & security:** how long submissions are kept, see [Retention](submissions.md#retention-and-purging), and
  *Ask for a captcha*.
- **Advanced** and **Connections** are listed apart, under *For administrators*.
- **Advanced:** the render variant and the text of the submit button. Only needed when your website shows the form
  differently.
- **Connections:** send every registration to another system, see [Integrations](integrations.md). Only shown when
  you may see connections.

### Preview

*Preview* in the toolbar of the *Settings* and *Steps & fields* tabs opens the saved form in a new tab, the way visitors see it
on your site, inside a page with your site's layout, also when it is a draft, is full or closed, or is not on any page yet. A yellow *Preview* bar marks the page. You can click
through every step, conditions and prices included; finishing shows the success screen but stores no submission and
sends no mails, payments or webhooks. Save your changes first: the preview shows the saved form. The preview opens on the
website address of the admin's host and stays available in that browser for an hour.

## Building a form

The *Steps & fields* tab is the form builder. The steps form a route of numbered cards at the top, each with its title
and number of fields, and *Add step* as a dashed card at the end; a card shows a warning icon when the step needs your
attention and an eye icon when it has a visibility rule. Everything under the route belongs to the open step:

- on the left, the step itself (*Step 2 of 4* with its title) followed by its fields;
- on the right, the settings of whatever is selected on the left. Their heading names it, for example *Settings of
  step 2* or *Settings of this field*, and they stay in view while you scroll through a long list of fields.

Click the step at the top of the left column, or its card in the route, to return to the step's own settings. Use the
arrow keys to move between steps. Save with the toolbar.

Each field is a card with an icon coloured by its group of field types and its label, on up to two lines. Below it one
line names the type and, where they apply, *Required*, the price (or the lowest and highest price of its choices) and
the number of fields per row of a repeatable group. A visibility rule shows as a badge in words, such as *Only if
Distance is 10 km or 15 km*.

<!-- screenshot: builder overview with steps, fields and settings panel -->

Each step is one page of the form, with a title and optional instructions. Visitors move forward with *Next* and back
with *Previous*; answers are kept when they go back. The progress bar only counts steps the visitor will see and updates while they answer.

- **Steps.** *Add step* adds one after the selected step. Drag a step card, or use *Move left* / *Move right* next to the
  step title, to change the order. Deleting a step first lists the fields and visibility rules it affects; a form always keeps one step.
- **Fields.** *Add field*, the dashed area below the fields, opens a searchable list of field types, grouped as *Basic*, *Choices*, *Prices*,
  *Text & media* and *Advanced*. The new field lands below the selected one. Drag fields to reorder them or onto
  another step to move them there, or use *Move up* / *Move down* and *Move to step*. *Duplicate* copies a field;
  deleting one first lists the rules, mails and prefill link that use it.
- **Settings.** Selecting a step or field opens its settings, grouped as *General*, *Options*, *Mail* and
  *Advanced*. *Question as visitors see it* is the text above the field on the website. Prices show the currency of
  the form (from the *Payment* tab) and take a comma or a dot; yes/no settings are switches. The type of an existing
  field cannot be changed: add a new field instead.
- **Repeatable groups** show their fields nested inside them; *Add field to group* only offers types that work in a
  group.

<!-- screenshot: field settings panel with "When to show this field?" -->

### Working with the keyboard

Everything in the builder works without a mouse. *Tab* moves through the steps, the fields of the selected step and
then the settings. Instead of dragging, use the arrow buttons next to a step or field, or *Move to step* below a
selected field. After moving, adding, duplicating or deleting, the keyboard stays where you were working: on the moved
item, on the new or copied field, or on the next item after a delete. *Escape* closes the list of field types. Screen
readers announce every change, for example "Field "Email" moved to position 2 of 5".

## Fields

| Field type | Use it for |
|------------|------------|
| Text, Multi-line text | Names, remarks. Limited to 255 and 5000 characters. |
| E-mail, Phone | Contact details. The e-mail field can receive the customer mail. |
| Country | A list of all countries in the visitor's language, EU countries first. Mails and exports show the country's name. |
| Date, Whole number, Decimal number | Birth dates, ages, amounts; numbers can have a minimum and maximum. |
| Checkbox | Consent, yes/no without a price. |
| Checkbox with price, Yes/no with price | Optional extras, for example a medal for € 3. |
| Choice with price | One or more options as a list, radio buttons or checkboxes; every option can have a price and *Places*. |
| Quantity with price | Unit price × quantity, with minimum, maximum, step and default; the receipt shows "3 × € 15,00". |
| Repeatable group | The same fields for every participant, see [Repeatable groups](#repeatable-groups). |
| File upload | Attachments, see [File uploads](#file-uploads). |
| Text / image | An explanation or image between fields. Takes no input. |
| Hidden value | A value from the page link, or a fixed value, stored without being shown. |

Every field has a label, an optional help text, *Required* and a width. **Prefill via link** gives the field a name for
the page link: with name `package`, the link `/order?package=gold` fills the field in. Choice fields only accept their
own option values, numbers must lie within their bounds, and invalid values are ignored. Tick **Visitor may not change a
value from the link** to show the field locked. Never use a link to grant a price, discount or access; a visitor can
edit the link.

Every field also has a **name**, the key its answers are stored under and the column in exports, mail variables and
webhook payloads. In the visual builder it is under *Advanced* as *Name in export and links*: a new field gets it from
its label (`Your e-mail` becomes `your_e_mail`, unique within the form) and follows the label until the form is saved.
Once a form has submissions a saved name is read-only, because the answers already sent stay stored under it. *Change
anyway* first shows how many submissions answered the field and which visibility rules, mails, prefill link and
webhooks use it.

A text field has the setting **Used for**: *First name* or *Last name* puts the answer as the person's name in the
list of submissions. With payments turned on, there is more: *Billing country* on a country field, and *Billing state
or province*, *Billing postal code*, *Company name* or *Tax number* on a text field. Payments read these answers, for
example to charge the right tax.
Each choice can be used by one field in the form, and not by a field inside a repeatable group; the problems overview
says so before saving.

### Repeatable groups

A repeatable group repeats its fields per row, for example once per participant. Set the minimum and maximum number of
rows; the server enforces both, and never allows more than the site limit (50 by default). Visitors add and remove rows
themselves. Prices inside a group count per row. File uploads cannot be used inside a group.

### File uploads

Choose the allowed kinds (*Images*, *PDF*, *Word/Excel*), the maximum size per file, the maximum number of files, and
whether the mail to you gets the files as attachments or as download links. The customer mail only lists the file
names. The type is checked on the file content, not its name; SVG is never accepted. Files are downloaded through the
admin only.

## Conditions: when is a field or step shown?

Every field, every step, every option of a choice field and every field inside a repeatable group has a **When to
show?** section. Choose *Always show* or *Only show if…* and build a rule as a sentence: *Show if [field] [is]
[value]*. Only fields that come earlier in the form are offered, grouped per step. For *is one of* and *is none of*,
tick the values; a long list, such as countries, opens behind a button. With two or more rules, choose whether *all*
or *any* must match.
Inside a repeatable group, *In this row* lets a participant's *Class* depend on the *School* of the same row.

The builder warns when a rule points to a deleted field or option, or can never match. Fields and steps with a rule show an *Only
visible under conditions* badge. Run `bin/console yiggle:hive:validate` to check all forms at once.

In the visual builder, a bar above the steps counts the *things to check* while you work: a step without fields, a
field without a label, a name used twice, a rule pointing to a deleted field or option, a required field whose rules
can never all be true, and a repeatable group without fields. Click a line to open that step or field. The bar only
warns; when saving is refused, the reason appears in the same list, linked to the step or field it is about.

Changes to an online form apply to new submissions as soon as you save. Once such a form has submissions, the
builder says so above the steps. When someone else saved the form after you opened it, your save is refused with
*Someone else changed this form. Reload to see their changes.*, on every tab of the form, so nobody overwrites
another editor's work by accident. Reload the form, then make your change again.

This is how a visitor moves through a form with conditions:

```mermaid
flowchart TD
    Start([Visitor opens the form]) --> Next{Next step exists?}
    Next -->|No| Finish([Submission stored])
    Next -->|Yes| StepRule{Step rule met?}
    StepRule -->|No| Skip[Step skipped] --> Next
    StepRule -->|Yes| Show[Show step with its visible fields]
    Show --> Answer[Visitor answers]
    Answer --> Live[Fields appear and disappear as rules change]
    Live --> Validate{Visible required fields filled?}
    Validate -->|No| Show
    Validate -->|Yes| Next
```

What a hidden field means:

- It is not required, and its value is not stored, even if the visitor filled it in before it was hidden.
- Its price does not count; the form's fixed price always does.
- Mails leave it out, and the export leaves its cell empty.

The server checks every rule again when the visitor finishes, so changing an earlier answer can never leave hidden
answers behind.

## Emails

The *Emails* tab is one page with the same list on the left as *Settings*. Each mail says who gets it, for example
"Mail to treasurer@example.com and 1 more" or "Confirmation to the address in “Your email”". A mail that is on but
reaches nobody (no receiver, or no address field chosen) is marked *Needs attention*. **Sender** and **Branding**
are listed under *For administrators*.

| Section | What you set |
|---------|--------------|
| **Mail to your organisation** | *Send a mail to your organisation* switch, **Send a mail to** (one or more receivers), subject, text, *Show submitted data* and, with payments, *Show cost overview*. |
| **Confirmation to the person who filled in the form** | *Send a confirmation…* switch, the field holding their email address, subject, text, **Extra texts** with their rules, and the same two checkboxes. |
| **Sender** and **Branding** | Sender address and name; brand color, logo, footer text and mail template. |

Both switches are on for a new form.

### Variables

Use **Insert data** below a subject or text to add a variable. The list shows general data first, then the fields per
step; the arrow keys move through it and the data lands where the cursor was:

| Variable | Inserts |
|----------|---------|
| `{{field_name}}` | The answer of that field; empty when the field was hidden. |
| `{{nickname\|friend}}` | The answer, or `friend` when it is empty. |
| `{{reference}}`, `{{date}}`, `{{form}}` | The submission reference people can read out (such as `K7M4-Q2XP`), its date and the form title. |
| `{{total}}`, `{{payment_status}}` | The amount and payment status, on forms with a price. |

For a repeatable group `participants`:

| Variable | Inserts |
|----------|---------|
| *Repeat per row (block)* | `{{#participants}}` … `{{/participants}}`: everything between is repeated per row; `{{firstName}}` inside it is the first name of that row, `{{nr}}` its number. |
| `{{participants}}` | One line per row, for example `1. Jan, Jansen, 5 km`. |
| `{{participants.count}}` | The number of rows. |
| `{{participants.firstName}}` | That field of all rows, for example `Jan, Piet`. |

### Rules in mails

Every receiver of the mail to you has a **When to send to this receiver?** section, for example to copy the route team
only for 25 km. The customer mail can have **Extra texts**, each with its own **When to show this text?** rule. Mails go
out after the form is finished, so these rules may use any field of the form.

### Look and testing

Under **Branding** you override the site's color, logo and footer for this form, or pick a registered
template. **Send test mail to me** in the toolbar sends both mails with example answers to your own address, using the
saved settings.

## Payments

A form costs money as soon as it has a price: a question with a price, or a fixed amount on the **Payment** tab. There
is no switch to turn this on or off; remove the prices and the form is free again. The total is the fixed amount plus
the prices of the visible questions. Payment settings have their own **Payment** tab on the form, next to *Emails*; it
is only there when payments are installed and you may edit forms. It is one page with a list on the left, like
*Settings*. A form without prices shows only the fixed amount and the sentence *This form costs nothing*.

With prices the tab asks **How do visitors pay?**:

- **Themselves, in cash or by bank transfer** (the default). Visitors see the prices and the total, the submission
  completes at once and the inbox, export and mails show the amount. Nothing else needs setting up: no way of paying,
  no shop settings, no invoices. Put `{{total}}` and your bank account in the confirmation mail to tell visitors what
  to transfer.
- **Online, when they send the form.** Visitors pay through a payment provider before the submission completes.
  *Pay through*, *Texts while paying* and *Payment mails* appear, and *Invoices* when the site sends invoices
  (`commerce.invoices.enabled`). The form can only go online once the
  chosen way of paying is ready; *Payment* is marked *Needs attention* until then.

*Customers* is marked *Needs attention* while the form lacks the VAT number or country field your answers need.

- **Payment:** the fixed amount on top of the question prices (leave it empty when only the questions have a price),
  *How do visitors pay?*, and with online payment *Pay through* (Mollie, or *Test payment* in debug mode). Below it
  the currency and *Show an overview of the costs*, the running receipt visitors see while filling in the form.
- **Texts while paying:** the title and message shown while a payment is processed and after it failed. Empty texts
  use standard texts.
- **Customers:** *What do visitors pay for?*, *Who buys?* and *Where are your customers?*, only on a form that sells
  more than a ticket to consumers in your own country, see [What is sold, who buys and where](#what-is-sold-who-buys-and-where).
- **Payment mails:** the mail when a payment failed and the reminder, see [Payment mails](#payment-mails).
- **Discount codes:** *Show a discount code field* and a *Manage discount codes* button to the list of codes.

### Prices, VAT and currency

Every price field has a **Tax rate**: *Standard rate (21%)*, *Reduced rate (9%)*, *Zero rate (0%)* or *No tax (exempt)*,
and *Prices are entered excluding tax*. *Second reduced rate* is offered once your country or your shop settings give it a
rate (see [Shop settings](shop-settings.md#tax-rates)). You pick the rate type, not the percentage: the percentages shown are the current rates of the seller's country, and the bundle
applies the rate in force on the day of the order. When a rate changes by law, existing price fields follow it on that
date without editing them; orders placed earlier keep the VAT they were placed with.

The bundle ships the EU rates and keeps them current in its releases; your country and whether you charge VAT are set
in the [Shop settings](shop-settings.md). You stay responsible for charging the right VAT: check the rates the
dropdown shows.

With rates set, receipts and mails show the subtotal excluding tax, the tax per rate and the total. VAT is calculated
per receipt line and rounded half up to whole minor units. The **currency** is set per form (EUR by default).

### What is sold, who buys and where

Three questions decide which VAT each customer pays. A form starts as a ticket or place for consumers in your own
country, which is what a simple registration is, and does not show them. A form that sells something else, to
businesses or abroad, set before 0.6, shows them on the **Payment** tab; you answer them and the bundle picks the VAT. They will move
to the shop settings with a per-form exception in 0.7.

- **What do visitors pay for?** *A ticket or place at an event or activity* (the default), *An event or activity
  attended online, live-streamed*, *A membership, fee or other service*, *Products we send*, *Products they collect* or
  *Something digital: a download or online access*. It decides whose VAT a customer from another country pays:

  | Visitors pay for | A consumer from another country pays | A business from another EU country with a VAT number pays |
  |---|---|---|
  | A ticket or place, products they collect | your VAT | your VAT |
  | An event attended online | their country's VAT, always | no VAT, the business accounts for it |
  | A membership, fee or other service | your VAT | no VAT, the business accounts for it (reverse charge) |
  | Products we send, something digital | your VAT, or their country's VAT once you are above the EU threshold | no VAT, the business accounts for it |

  This table is for a seller in the EU. For a customer outside the EU, products you send are an export at 0%; something
  digital and an online event carry your VAT, unless you are registered for VAT in the customer's country, which then
  charges its own VAT on something digital. A seller outside the EU charges their own rate to every customer. A live event
  people follow online is an online event; a recording they watch later is something digital. The EU threshold is a question
  in the [Shop settings](shop-settings.md#tax), asked once a form sells products you send or something digital.
- **Who buys?** *Consumers only* (the default), *Consumers and businesses* or *Businesses only*. With businesses, add a
  text field *Used for* the *Tax number* where it can change the tax (in the EU: a service, products you send, something
  digital), and one for the *Company name* if you need it. Where a tax number changes nothing, a note says so; ask it
  only when businesses want it on their invoice. With *Consumers and businesses*, a customer who fills in a company
  name or a tax number your country's rules recognise buys as a business.
- **Where are your customers?** *Only in my own country* (the default) or *Also abroad*. With the second, add a
  *Country* field *Used for* the *Billing country*, and where taxes differ per state or province fields for the *Billing
  state or province* and *Billing postal code*; the table above shows what the country changes. A note beside the
  question says what customers outside your rules' reach pay; for something digital the shop settings can charge it
  where you are registered (see [Shop settings](shop-settings.md#selling-something-digital-outside-the-eu)).

**What stays yours to do.** 0% for products sent to a business in another EU country or outside the EU needs proof
that they left the country, and sales to EU businesses go in your recapitulative statement (ICP); the bundle keeps no
such proof. Many membership fees are exempt: set their price field to *No tax (exempt)*.

**No tax advice.** These rules follow the text of the EU VAT Directive, as the maintainers read it; no tax adviser
reviewed them, and you stay responsible for the VAT you charge. Each rule and its source is listed in
[ADR 027](../adr/027-vat-follows-the-place-of-supply.md). Found a mistake? Please report it.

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

### Discount codes

Manage codes under *Yiggle Hive > Discount codes*. The list holds single codes and series of codes together,
newest first; searching for a code also finds the series it belongs to. **Add** first asks *One code for everyone* or
*A personal code per person* (a series, below). A single code has an amount or percentage (two cards to choose from),
from/until, a maximum number of uses and optionally only certain forms; the form picker only offers forms you may
edit. Switch on **Show a discount code field** on the form's *Payment* tab to add
the field to its last step. The discount is its own line on the receipt; the total never goes below zero. Unknown, expired and used-up
codes all get the same message. A use counts when the submission is paid or completed without payment.

#### Series of codes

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

### Capacity and closing date

With *Limit the number of registrations* or *Close the form on a date* turned on, the form shows the *Message when full or closed* once it is
full or past the date. Options of a choice field with price can have *Places*: a full option stays visible as "– full"
but cannot be chosen. Paid and completed submissions hold a place; a submission waiting for payment holds it for 30
minutes after its payment started. A payment that fails, expires or is cancelled gives its places back at once; trying again checks for a free place first. Some ways of paying, such as a bank transfer, can complete days later: the registration then completes anyway, because the money is in, and takes its places back. When they were taken by someone else in the meantime, it is *Over the limit*: the inbox marks it, its detail says how many places too many it takes, the mail for your organisation says so at the top, and the form overview warns that more places are taken than there are. Decide yourself whether to make room or cancel and refund it. In the form builder, an option's *Places* shows how many are taken, for example "12 of 50 taken, 3 waiting for payment". Two visitors can never take the last place. The forms list shows the places taken.

A place is one registration by default. A form with a repeatable group, such as *Participants*, can count every
entry of that group instead: set *What counts as a place?* under the maximum to *Every entry in "Participants"*. A
family that registers four walkers then takes four places, and a registration with more entries than places left is
refused with the *full* message. *Places* on an option of a choice field inside a repeatable group always count once
per entry that chooses it, so a 10 km route with 3 places refuses a fourth walker on that route. A registration
without entries takes no place; set a minimum number of entries on the group when every registration needs one.

### What happens to a payment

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
    completed --> [*]
    refunded --> [*]
```

| Status | The visitor sees | What happens |
|--------|------------------|--------------|
| `open`, `pending` | *Processing* screen; refreshing checks again | The submission waits. |
| `completed` | Success screen | Submission completed, confirmation sent, webhooks fired. |
| `cancelled`, `failed`, `expired` | Failure screen with **Retry payment** | The same submission gets a new payment attempt. |
| `refunded` | Refund message | Only full refunds; a partial refund keeps `completed`. |

The bundle never trusts the browser: it asks the provider for the status. Every attempt stays visible in the
submission's history.

### Payment mails

The customer gets the confirmation after a successful payment. Under **Payment mails** on the *Payment* tab you can also
switch on a mail when a payment failed or was cancelled, and a reminder when it is still open after a number of hours
(24 by default). Both contain a **Pay now** button that opens a page, valid for 14 days, where the customer starts a new
payment for the same registration. Every mail is sent at most once per registration.

## Webhooks

Sending the answers to another system, testing that connection and its secret are described in
[Integrations](integrations.md).

