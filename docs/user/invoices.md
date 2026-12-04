# Invoices and credit notes

> **Who is this for:** organisers and editors of forms that take payments.
> **What you will know:** how to turn invoices on, when an invoice and a credit note are made and how they are
> numbered.

## Turning invoices on

On a paying form, the *Payment* tab asks **Send an invoice?**:

- **Off** (default): the customer gets the receipt in the confirmation mail, as before.
- **When the payment comes in**: the moment the payment is completed, the order gets an invoice.

An invoice needs your business details. While the [shop settings](shop-settings.md) still lack one of them, the choice
cannot be changed and the tab shows **Fill in business details**, which opens the shop settings. A form that already
sends invoices keeps doing so; when a detail is missing at the moment a payment comes in, no invoice is made for that
payment.

## What an invoice holds

An invoice is made once and never changes afterwards, not even when you change a price, your business details or the
form, or when the submission is deleted. It keeps:

- its number and date;
- your business details at that moment;
- the customer's country, and for a business its company name and VAT number;
- every line of the order with its quantity, price and VAT;
- the VAT per rate, summed from the lines, and *VAT reverse-charged* when the customer accounts for the VAT.

## How the customer gets it

The confirmation mail has a **Download your invoice** button. The link is personal: it opens this one invoice, works
for 30 days and is never shown to search engines. When `dompdf/dompdf` is installed the invoice is a PDF, otherwise a
page the customer can print or save.

## In the inbox

In the *Submissions* tab, the person's **Documents** block lists their invoice and credit notes with number, date and
amount. **Download** saves the file; it needs permission to view the form's submissions.

## Credit notes

When a payment is refunded in full at the payment provider, a credit note is made for the invoice: the same lines with
negative amounts, and the number of the invoice it corrects.

## Numbers

Invoices and credit notes share one series in the format you set in the [shop settings](shop-settings.md#invoices).
Numbers run on without gaps: two payments at the same moment never get the same number, and no number is skipped.
With the year in the number, the series starts at 1 again each year.
