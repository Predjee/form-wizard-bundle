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
5. On a form with *Limit the number of registrations* or options with *Places*, tick *Release the place for someone
   else* when the person no longer comes. The place becomes free once the money is refunded; leave it unticked to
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
- The order becomes *Partly refunded*, or *Refunded* once nothing is left. The *Refunded* filter chip finds them.
- When the form sends invoices, a credit note is created for the refunded lines; see [Invoices](invoices.md).
- When *Mail when money is refunded* is on (the form's *Payment* tab, off by default), the person gets a mail with a
  link to the credit note.
- A connection that listens to refunds gets the event `submission.refunded`; see [Integrations](integrations.md).
- The refund is in Sulu's activity log, with who made it.

## When the button is missing

| You see | Why | What to do |
|---------|-----|------------|
| No *Refund money…* and no hint | The person has not paid, or everything is refunded already. | Nothing. |
| "This payment cannot be refunded from here…" | The payment provider of this payment cannot refund from the site. | Refund it in the provider's dashboard; the site picks up a full refund made there. |
| No *Refund money…* although the person paid | Your role may not refund. | Ask an administrator for edit on the payment permission, on this form too if it has permissions of its own; see [Permissions per form](form-permissions.md). |

Refunding needs view on the submissions and edit on `yiggle.dynamic_form_wizard_payment`, both checked per form.
