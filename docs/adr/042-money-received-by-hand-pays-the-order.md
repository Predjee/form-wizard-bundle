# ADR 042: Let an editor mark money paid in cash or by transfer as received, and invoice it like an online payment

## Status

Accepted (2026-12-14). Supersedes the part of [ADR 025](025-what-a-form-costs-follows-from-its-prices.md) §2 that
gives a form paid in cash or by transfer no invoices.

## Context

A form paid in cash or by transfer (`PaymentMode::Offline`) completes the submission at once and places an order, but
nothing ever pays that order: it stays `OrderState::Placed`. The inbox cannot tell paid from unpaid, and nothing that
follows a payment happens.

Whether a customer needs an invoice depends on who buys, not on how they pay. Since the shop settings ask *Who buys?*,
a shop can sell to businesses, and a business that pays by transfer is entitled to an invoice. ADR 025 ruled invoices
out for these forms because no payment was ever recorded for them.

## Decision

1. **An editor marks the money as received.** `Order::receivePayment()` pays a placed order on a day from the day of
   the order up to today (`Order::canReceivePaymentOn()`); a second call changes nothing.
   `Order::undoReceivedPayment()` takes it back. `OfflinePayments` allows both only for an order of an offline form
   that never had an online payment (no `SubmissionPayment`), and allows undoing only while the order has no invoice.
   Both are admin messages on `sulu_message_bus` (`ReceiveOfflinePaymentMessage`, `UndoOfflinePaymentMessage`) and
   activity log entries. They need view and edit on the form's submissions.
2. **A received payment is a payment.** Marking dispatches `OrderPaidEvent` after the order is stored, just like a
   completed online payment, so everything that listens to it follows, among them `IssueInvoiceOnPayment`.
3. **Invoices are per form, for every form that costs money.** *Send an invoice?* (`InvoiceMode`) shows for offline
   forms too. The editor marking a payment decides nothing about the invoice; the dialog only shows that one follows.
   The invoice reaches the customer through the confirmation mail, which went out before the money came in, so the
   dialog offers to send it again (on by default).
4. **Work still to do is not the same as the handled mark.** `StillToDoInterface` (tag `yiggle_hive.still_to_do`)
   lets a context keep a submission under *To do* until its work is done. `UnpaidOrdersStillToDo` keeps an order
   whose money has not come in there; the *Not yet paid* view (`NotYetPaidInboxFilter`) lists the same orders.

## Consequences

- An offline order now becomes paid, so the inbox, export (*Paid on*) and webhooks can tell paid from unpaid.
- Listeners to `OrderPaidEvent` must not assume a provider payment exists.
- An invoice issued for a payment marked by mistake can only be corrected with a credit note; that is why undo stops
  there.
- Bank transfers usually get their invoice *before* payment, as the request to pay. This decision only invoices on
  receipt; an invoice on placing the order needs an invoice that can be open, and is a separate decision.

## Alternatives considered

- **No invoice for a payment received by hand (keep ADR 025):** leaves a shop that sells to businesses unable to
  invoice a transfer at all.
- **A choice per payment in the *Mark as paid* dialog:** puts a bookkeeping decision in the hands of whoever marks the
  payment; some customers would get an invoice and others not, for no recorded reason.
- **Keep unpaid orders under *To do* by marking the submission as not handled:** the editor's handled mark would be
  overwritten and could be cleared while the money is still missing.

## Affected contexts

`Ordering` (`Order`, `OfflinePayments`, admin messages, inbox view, export column), `Payment` (money section actions,
*Send an invoice?* for offline forms), `Submission` (`StillToDoInterface`, `SubmissionListFilter::$stillToDo`).

## Enforcement

- `OrderTest` covers the days a payment can be received on and that it pays once.
- `OfflinePaymentAdminFunctionalTest` covers the endpoints: paid once when sent twice, an online order refused, undo
  refused once an invoice exists, the permissions, and the *Not yet paid* and *To do* views.
