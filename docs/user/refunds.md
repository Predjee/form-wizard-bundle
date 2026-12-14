# Refunds

> **Who is this for:** editors who send money back to people who paid through a form.
> **What you will know:** how to refund all or part of an order from the inbox, what happens afterwards, and why the
> button is sometimes missing.

## Refunding someone

1. Open the form, go to its **Submissions** tab and pick the person.
2. In the **Payment** block, click *Refund money…*.
3. Choose *Everything that is left*, or *Part of it* and enter how many of each line go back. You can never choose more
   than is left of a line.
4. Read the amount: "€ 45,00 goes back to the customer's bank account." The amount is worked out by the site from what
   the person paid, discounts included, and refreshes on every change.
5. On a form with *Limit the number of registrations* or options with *Places*, switch on *Release the place for
   someone else* when the person no longer comes. The place becomes free once the money is refunded; leave it off to
   keep it taken.
6. Click *Refund € 45,00*. The button names the amount, so you see what you confirm.

The dialog works with the keyboard alone: *Tab* moves between the choices and the buttons, the arrow keys switch
between *Everything that is left* and *Part of it* and change a quantity, *Escape* closes the dialog without a refund.

A refund cannot be undone. Clicking twice, or trying again after an error, never refunds twice: the dialog sends the
same request every time. Close the dialog and open it again for another refund.

## What happens afterwards

- The payment provider sends the money back. Most refunds are done at once; some take a while, and the person shows
  "€ 45,00 is on its way to the customer." until the provider confirms it.
- Each line shows how much of it is refunded ("1 of 2 refunded"), and the block shows the total refunded.
- The order becomes *Partly refunded*, or *Refunded* once nothing is left. The *Refunded* view in the inbox finds them.
- When the form sends invoices, a credit note is created for the refunded lines; see [Invoices](invoices.md).
- When *Mail when money is refunded* is on (the form's *Payment* tab, off by default), the person gets a mail with a
  link to the credit note.
- A connection that listens to refunds gets the event `submission.refunded`; see [Integrations](integrations.md).
- The refund is in Sulu's activity log, with who made it.

## Money the order does not keep

Two things can bring in money an order does not keep:

- **Paid twice.** Someone starts a second payment while the first is still open, and pays both.
- **Paid after cancelling.** You cancel a registration while its payment is still open, and the person pays after
  all. The registration stays cancelled and the order stays unpaid: no invoice is made.

The inbox marks the person *Paid twice* or *Paid after cancelling* and keeps them under *To do* until the money is
back. When the form mails your organisation, that mail is sent again with the same warning.

To send it back, open the person: the warning names the amount and has *Send back € 28,00…*. The dialog sends that
payment back in full. The order, the payment it keeps and its invoice stay as they are, and nothing is mailed to the
person. Like any refund it cannot be undone, and clicking twice sends the money back once. When the button is missing,
the payment provider cannot refund from the site (send it back in the provider's dashboard) or your role may not
refund.

## Refunds and chargebacks at the payment provider

- **A refund made in the provider's dashboard** reaches the site when the provider reports it: the order becomes
  *Partly refunded* or *Refunded*, and a credit note is created for the amount when the form sends invoices. A
  partial refund there names no lines, so the credit note spreads the amount over what is left of each line.
- **A chargeback**, when the customer's bank takes a payment back, marks the payment and the order *Charged back*.
  The *Charged back* view in the inbox finds them; on a form that follows up its submissions the person is back
  under *To do*. The customer gets no mail and no credit note is made: settle it with the customer or the provider
  first.

## When the button is missing

| You see | Why | What to do |
|---------|-----|------------|
| No *Refund money…* and no hint | The person has not paid, or everything is refunded already. | Nothing. |
| "This payment cannot be refunded from here…" | The payment provider of this payment cannot refund from the site. | Refund it in the provider's dashboard; the site picks up a refund made there, also a partial one. |
| No *Refund money…* on a *Charged back* order | The customer's bank took the money back already. | Settle it with the customer or the payment provider. |
| No *Refund money…* although the person paid | Your role may not refund. | Ask an administrator for edit on the payment permission, on this form too if it has permissions of its own; see [Permissions per form](form-permissions.md). |

Refunding needs view on the submissions and edit on `yiggle.hive.payment`, both checked per form.
