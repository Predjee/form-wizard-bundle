# Submissions

> **Who is this for:** editors and site builders working with what visitors sent.
> **What you will know:** how to find, read and export submissions, and how retention removes them.

Submissions contain personal data. Only roles with `VIEW` on `yiggle.dynamic_form_wizard_submissions` see them; see
[Operating](operating.md#before-you-go-live) for the permissions.

## The list

Open a form and go to its **Submissions** tab. The list shows the newest first, with reference, date, the customer's
e-mail address, total, payment status and whether the confirmation was sent.

- **Search** matches the reference and any answer.
- **Filter** on payment status, period and *Handled*.
- **Send confirmation again** (needs `EDIT`) sends the confirmation of the selected paid or free submissions right away.
  When it was never sent, the customer mail and the mail to you both go out and the queue will not send them a second
  time. When it was sent before, only the customer gets it again.

## The detail

**Open** a submission to see all answers with their label, per step, the costs, and the history: submitted, payment
started, every payment attempt, paid, every mail sent, marked handled.

With `EDIT` you can tick **Mark as handled** and keep an **Internal note**; the customer never sees the note. Files are
downloaded from the detail, the link in the mail or the export. With `DELETE` a submission can be deleted, including its
files.

## Export

**Export** on a form (needs `VIEW` on `yiggle.dynamic_form_wizard_submissions_export`) opens a dialog:

| Choice | Options |
|--------|---------|
| File type | **Excel (.xlsx)** with a bold, frozen header, filter buttons, fitted columns and real dates and amounts; or **CSV**. Excel needs PHP's `zip` extension; without it only CSV is offered. |
| Payment statuses | Forms with payments export only paid submissions by default. Both formats have a *Payment status* column. |
| Period, total range | From/until and a minimum and maximum total. |
| Answer filters | Any field of the form, with the same operators as the rule builder. A filter on a field inside a repeatable group keeps only the matching rows. |

Every configured field is a column, also when it was hidden for a submission (the cell is then empty). A repeatable
group adds one row per group row. With VAT rates set, the export adds *Total excl. VAT* and *VAT*. Values that look
like a spreadsheet formula are neutralized, so opening an export is safe.

## Retention and purging

Every form has **Keep submissions**: 3, 6, 12 or 24 months, forever, or the site default (`retention.months`, see
[Configuration](configuration.md#retention)). New forms keep submissions for 12 months.

The purge command deletes expired submissions, including their files. Run it daily (see
[Installation](installation.md#6-run-the-worker-and-the-scheduled-commands)):

```bash
bin/console yiggle:form-wizard:purge --dry-run          # see the numbers first
bin/console yiggle:form-wizard:purge --anonymize-paid
```

| Option | Effect |
|--------|--------|
| `--dry-run` | Shows what would be deleted, without deleting. |
| `--anonymize-paid` | Keeps paid and refunded submissions for the bookkeeping (amount, status, date, reference) without answers, files or internal note. Same as `retention.anonymize_paid: true`. |
| `--older-than=<months>` | Overrides every form's period. |
| `--form=<uuid>` | With `--older-than`, limits the purge to one form. |

Files of forms that were never finished are removed separately:

```bash
bin/console yiggle:form-wizard:purge-uploads --older-than=24
```

### Personal data requests

When someone asks for their data, find, export or delete every submission that contains their e-mail address:

```bash
bin/console yiggle:form-wizard:personal-data jan@example.com
bin/console yiggle:form-wizard:personal-data jan@example.com --export=jan.json
bin/console yiggle:form-wizard:personal-data jan@example.com --delete
```
