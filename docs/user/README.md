# User guide

> **Who is this for:** site builders and editors who install and use the bundle; no knowledge of its internals needed.
> **What you will know:** which page answers your question, in the order you will need them.

| Page | Covers |
|------|--------|
| [Installation](installation.md) | Composer, install command, migrations, admin build, Messenger worker, cron |
| [Configuration](configuration.md) | Every option, when to change it, mail and upload storage |
| [Styling](styling.md) | Colours and sizes you can change, how your CSS wins, what stays stable |
| [Form overview](form-overview.md) | The *Overview* tab of a form: status, registrations, latest submissions, warnings |
| [Building forms](building-forms.md) | Steps, fields, repeatable groups, conditions, mails, places |
| [Integrations](integrations.md) | Sending submissions to other systems (webhooks), test messages, secrets, payload |
| [Submissions](submissions.md) | List, detail, export filters, retention and purging |
| [Permissions per form](form-permissions.md) | Limiting a form, its submissions and exports to the roles of one team |
| [Operating](operating.md) | Monitoring, failed messages, spam guard, troubleshooting |
| [Upgrading](upgrading.md) | Where to find the upgrade steps for your version |

## Preview: money for forms

Prices, payments, discount codes, VAT, invoices and refunds are switched on with `commerce.enabled`
([Configuration](configuration.md#payments)). They work and run on live sites, but are experimental until 0.7: their
settings and PHP contract may still change in a release, with the steps in [UPGRADE](../../UPGRADE.md).

| Page | Covers |
|------|--------|
| [Payments](payments.md) | Prices, paying online or offline, VAT on a form, discount codes, what happens to a payment |
| [Shop settings](shop-settings.md) | Business details, tax status and invoice numbers for forms that take payments |
| [Tax](tax.md) | Which tax rules apply to your shop: EU VAT or your own rates, and where you set them up |
| [Invoices](invoices.md) | Turning invoices on, what an invoice holds, credit notes, numbering |
| [Refunds](refunds.md) | Sending money back from the inbox, partial refunds, what the customer gets |
