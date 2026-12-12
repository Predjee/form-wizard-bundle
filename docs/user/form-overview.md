# Form overview

> **Who is this for:** editors who look after a form.
> **What you will know:** what the *Overview* tab shows and what each warning asks you to do.

An existing form opens on its **Overview** tab. It only reads: every *Fix* and *Change* takes you to the tab where you
change that part, and opens the right section there; on the *Settings* tab it scrolls to that section. You only see the parts your role allows; for example, the latest
submissions need `VIEW` on `yiggle.hive.submissions`.

## What it shows

- **Status:** *Online* or *Draft*, and until when the form is open ("Never closes" without a closing date).
- **Registrations:** how many people registered, against the maximum when there is one.
- **Latest submissions:** the five newest, with date and status, and a link to all of them. Answers are never shown
  here.
- **At a glance:** one sentence per settings section, grouped by tab, each with *Change*.

A form without questions shows **Add the first question** instead of registrations and submissions. When nothing
needs attention, the overview says so with a check mark.

## Warnings

| Warning | What it means | Where you fix it |
|---------|---------------|------------------|
| The form is a draft | Visitors cannot see the form, only the preview works. A new form is a draft until you put it online. | *Settings* → *General*: set *Status* to *Online*; this needs at least one question. |
| The form has no questions yet | There is no step, so there is nothing to fill in. | *Steps & fields* |
| Things in the steps and fields need a look | The steps contain problems, such as an empty step, a field without a label or a rule pointing to a deleted field. The problems bar on *Steps & fields* lists them. | *Steps & fields* |
| Nobody receives the mail for your organisation | The mail to your organisation is on, but has no receivers, so nobody hears about new submissions. | *Emails* → *Mail to your organisation*: add a receiver or switch the mail off. |
| The confirmation goes nowhere | The confirmation to visitors is on, but no question is chosen for their email address. | *Emails* → *Confirmation to visitors*: choose the question, or switch the confirmation off. |
| The closing date has passed | Nobody can register any more. | *Settings* → *Registering*: move or remove the closing date. |
| All places are taken | The maximum number of registrations is reached. | *Settings* → *Registering*: raise or remove the maximum. |
| Payment is on, but no way of paying is ready | Visitors would be asked to pay without a payment provider to pay with. Only shown to roles that may see the payment settings. | *Payment*: choose an enabled payment provider. |

A section the *Emails* tab marks *Needs attention* is always in this list as well: both read the same state.

The *Payment* tab is only there for roles that may change both the form and its payment settings; others see the
warning without a *Fix* link.
