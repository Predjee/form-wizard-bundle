# Invoices and credit notes

> **Who is this for:** organisers and editors of forms that cost money.
> **What you will know:** how to turn invoices on, when an invoice and a credit note are made and how they are
> numbered.

## Turning invoices on

On a form that costs money, the *Payment* tab asks **Send an invoice?**:

- **Off** (default): the customer gets the receipt in the confirmation mail, as before.
- **When the payment comes in**: the moment the payment is completed, the order gets an invoice. On a form paid in
  cash or by transfer that is when an editor marks the payment as received; see
  [Payments](payments.md#payments-in-cash-or-by-transfer).

An invoice needs your business details. While the [shop settings](shop-settings.md) still lack one of them, the choice
cannot be changed and the tab shows **Fill in business details**, which opens the shop settings. A form that already
sends invoices keeps doing so. When a detail is missing at the moment a payment comes in, the payment is remembered as
owed an invoice: once you fill in the missing detail, the invoice is made, dated that day, followed by a credit note
for every refund made in the meantime. Until then *Paid orders without invoice* on the
[Processing overview](operating.md#monitoring) counts it.

## What an invoice holds

An invoice is made once and never changes afterwards, not even when you change a price, your business details or the
form, or when the submission is deleted. It keeps:

- its number and date;
- your business details at that moment;
- the customer's country, and for a business its company name and VAT number;
- every line of the order with its quantity, price and VAT;
- the VAT per rate, summed from the lines, and *VAT reverse-charged* when the customer accounts for the VAT.

## How the customer gets it

The confirmation mail has a **Download your invoice** button. For a payment in cash or by transfer the
confirmation went out before the money came in, so marking the payment as paid sends it again with the button. The link is personal: it opens this one invoice, works
for 30 days and is never shown to search engines. When `dompdf/dompdf` is installed the invoice is a PDF, otherwise a
page the customer can print or save.

## In the inbox

In the *Submissions* tab, the person's **Documents** block lists their invoice and credit notes with number, date and
amount. **Download** saves the file; it needs permission to view the form's submissions.

## Finding an invoice

Type an invoice or credit note number in Sulu's search: the result opens the person's submission in the form's inbox.
You see it when you may view the form's submissions.

In the export, forms that issued an invoice get the columns **Invoice number** and **Credit note number**.

## Credit notes

Every refund gets a credit note with the number of the invoice it corrects. A refund of everything credits the
invoice line by line; a partial refund credits only the refunded items, at what the customer paid for them after the
discount. A full refund made in the payment provider's dashboard gets a credit note for whatever was not refunded yet.

## Numbers

Invoices and credit notes share one series in the format you set in the [shop settings](shop-settings.md#invoices).
Numbers run on without gaps: two payments at the same moment never get the same number, and no number is skipped.
With the year in the number, the series starts at 1 again each year.

## Keeping invoices

The law asks you to keep invoices for years, so they outlive the answers:

- Retention never deletes a submission with an invoice younger than `commerce.invoices.keep_years` (7 by default, see
  [Configuration](configuration.md#payments)). It removes the answers, files and internal note and keeps the record
  that links the invoice to its order. After that period the submission is deleted as usual.
- The invoice itself is never deleted, also not when the submission is: it keeps the business details, the customer's
  country, company name and VAT number, and the lines.
- A personal data request (`yiggle:hive:personal-data`) lists a person's invoice and credit note numbers and
  exports each document under `invoices`. `--delete` keeps a submission with an invoice as a record without
  answers, files and internal note, like the retention purge, and never deletes the invoices you must keep.

## For integrations

The webhook payload carries `submission.invoiceNumber` and `submission.creditNoteNumber`, see
[Integrations](integrations.md). Code can listen to `InvoiceIssuedEvent` and `CreditNoteIssuedEvent`.
