# Changelog

All notable changes to this project will be documented in this file. Upgrade steps and the full list of renamed
classes, templates, translation keys and configuration options are in [UPGRADE.md](UPGRADE.md).

---

## [0.8.0] - Unreleased

## [0.7.2] - 2026-12-17

### Fixed

- **A partial save keeps the way of paying.** Saving a form's payment settings without `paymentProvider` or
  `fixedAmount`, as an API client or host that only changes another setting does, no longer clears them. A priced
  form created online without choosing a provider now goes online through the site's only payment provider instead
  of being refused. The admin always sent both values, so editors saw no difference.

## [0.7.1] - 2026-12-16

### Changed

- **Code comments** say only what the code cannot: the comments that repeated names or told history are gone, the
  contracts of the `@api` types are shorter. No behaviour changes; nothing to do for an upgrade.

## [0.7.0] - 2026-12-16

### Money

#### Changed

- **Prices, payments, discount codes, VAT and orders are stable.** Their `@api` types are no longer
  `@experimental` and follow semantic versioning like the forms. They stay off unless `commerce.enabled` is set.
- **Who buys and where are answered once, in the shop settings.** *Who buys?* and *Where are your customers?* moved
  to the *Tax* section of the shop settings; every form follows them. A form that sells to other customers chooses
  *Different for this form* under *Customers* on its *Payment* tab. A seller who charges no tax sees neither.
- **What is sold belongs to each price, not to the form.** *What do visitors pay for?* is gone. A price on a form
  sells a ticket or place; an option source or order line source says what else it sells, per option or line, so one
  form can sell a ticket and a download with the right VAT on each.
- **The EU threshold and the registrations outside the EU** are asked once the shop or a form sells abroad.
- **Upgrade:** the answers most forms gave become the shop's, a form that differs keeps its own, and what a form sold
  moves onto its price fields, so every price keeps its VAT.
- **Payment providers report money, not only a status.** `PaymentProviderInterface::fetchStatus()` becomes
  `fetchPayment()` and returns a `ProviderPayment` with the status and the amounts refunded and charged back.
  `startPayment()` returns a `ProviderCheckout` with the provider's id and the checkout URL; the bundle stores the id.
- **Consumers see prices including VAT.** The order summary and the confirmation mail show a consumer the total and,
  under it, how much VAT it includes per rate; a business still sees the subtotal excluding VAT, the VAT per rate and
  the total. A form for consumers and businesses follows what the customer fills in, and the receipt switches while
  they do. Amounts and invoices are unchanged. A form for consumers only keeps *Prices are entered excluding tax*
  under *Advanced*.
- **A seller who charges no tax is not asked or told about tax.** With *You charge tax* off, prices are charged as
  entered without tax rows on receipts, mails, the inbox or webhooks (they used to show *VAT exempt*), price fields
  no longer ask for a tax rate, the tax number, region and postal code roles are not offered, and a tax number is
  neither checked nor able to stop a step. Turning tax on again restores the stored rates.
- **Mail settings only offer what the form can send.** *Show cost overview* appears only for a form that costs
  money, and *Insert data* offers *Payment status* only for a form paid online. A stored choice is kept.
- **The inbox shows money views only for a form that takes money.** *Refunded* appears for a form that costs money,
  *Awaiting payment* and *Charged back* only for a form paid online.
- **Shop settings ask only what the seller's tax needs.** *Tax number* appears while you charge tax, *Check VAT
  numbers* only while the shop or a form sells to businesses, and *State or province* only for a country whose tax
  regime differs per region, which no bundled regime does. A stored answer is kept.
- **Without money, the builder does not offer price fields.** On an installation without money the palette leaves out
  *Choice with price*, *Yes/no with price*, *Checkbox with price* and *Quantity with price*; a field of one of these
  types already on a form stays. With money on, every form offers them, also a free one.
- **A priced form pays online when the site has a payment provider.** A form whose payment settings were never saved
  pays through the only enabled provider, such as Mollie, instead of in cash or by transfer; with no provider or
  several it stays offline. A form keeps the choice it saved.
- **One name for every tax row.** The order summary, the mails, the inbox and the invoice name tax rows the same way,
  and a seller who charges no tax shows one exempt row instead of one per category. Templates get
  `hive_tax_label()` and `hive_tax_included()`; a `receipt.vat` row in webhooks no longer carries `category`.
- **The money interfaces only let you read.** Payments, orders, refunds and the payment settings per form are changed
  by the bundle alone, so a host cannot skip the duplicate-webhook claim, the holds or the mails; see
  [UPGRADE.md](UPGRADE.md) for each removed method. A payment's amount is `Money`, like an order's total and a
  refund's amount, and `OrderRefundedEvent` always carries its refund.

#### Added

- **Chargebacks.** A payment the customer's bank takes back becomes *Charged back*, and so does its order. The inbox
  has a *Charged back* view, the person shows under *To do* again, webhooks carry `paymentStatus` `charged_back`, and
  `PaymentChargedBackEvent` is dispatched. The customer gets no mail.
- **Payments in cash or by transfer can be marked as received.** *Mark as paid…* in the inbox pays the order on the
  day the money came in and dispatches `OrderPaidEvent`; *Undo "paid"* takes it back until an invoice is made. Until
  then the person shows under the new *Not yet paid* view and under *To do*, and the export of such a form has a
  *Paid on* column.
- **A paid order whose invoice was missed still gets one.** When a payment comes in while a business detail is
  missing, or issuing fails, the order is remembered as owed an invoice. Completing the business details issues it,
  dated that day, followed by the credit notes of refunds made since; the queue does this through
  `IssueMissedInvoices`, which you route to `async` like the other bundle messages. The Processing overview shows
  *Paid orders without invoice*, and `bin/console yiggle:hive:invoices:issue-missed` issues them on demand. `BusinessDetailsCompletedEvent`
  is dispatched when the business details become complete.
- **Invoices for payments in cash or by transfer.** *Send an invoice?* is offered on every form that costs money; a
  marked payment gets its invoice and, if the editor wants, the confirmation with the link to it again.
- **Invoices store their e-invoice VAT codes.** Every invoice and credit note records, per line and per VAT row, the
  EN 16931 VAT category (`code`, such as `S`, `AE` or `K`) and exemption reason (`exemptionReason`, such as
  `VATEX-EU-AE`), and per line the unit (`unitCode`, `C62`), in the arrays `InvoiceInterface` returns. Invoices
  issued before 0.7 lack these keys. The PDF does not change.
- **The invoice knows who it is made out to.** A text field can be *Used for* *Billing street and number*, *Billing
  city* or *Reference for the invoice* (the reference only counts for a business), and *Billing postal code* is offered
  also when you charge no tax. The order keeps these answers and the person's name, and the invoice's customer holds
  `name`, `street`, `postalCode`, `city`, `reference` and `countryCode` (also for a customer in your own country).
- **A Peppol ID in the shop settings.** *Peppol ID for e-invoices* is asked when you sell to businesses; left empty, a
  Dutch seller's chamber of commerce number or a Belgian seller's enterprise number is used. The invoice's seller
  holds it as `electronicAddress`. See UPGRADE.md for what to complete before 0.8 sends e-invoices.

- **Money the order does not keep is shown and can go back.** A second payment of a paid order, or a payment that
  completes after the registration was cancelled, no longer passes unnoticed: the inbox marks the person *Paid twice*
  or *Paid after cancelling* and keeps them under *To do*, the mail to your organisation is sent again with a warning,
  and *Send back…* refunds that payment in full without touching the order or the payment it keeps.
  `ExtraPaymentReceivedEvent` is dispatched. A payment that completes after cancelling no longer pays the order.

#### Fixed

- **A partial refund made in the payment provider's dashboard** is recorded: the order becomes *Partly refunded* and
  a credit note is created for that amount. Before, only a full refund made there was picked up.
- **A charged-back payment** shows *Charged back* in mails instead of a translation key.
- **The payment description** sent to the payment provider, which the customer sees on their bank statement, is the
  form title and reference again instead of a translation key.

### Forms

#### Changed

- **Limits slide instead of resetting on the hour.** Finished forms, previews, discount codes, VAT number checks and
  customer mails are counted with Symfony RateLimiter over a sliding `spam_protection.interval`, so a client cannot
  use a limit twice around the end of a window. The options keep their names and defaults.
- **Every discount code checked counts once against `max_discount_attempts`**, a valid one too; checking the same
  code again does not count.
- **Unfinished uploads are purged on the bundle's schedule.** With `symfony/scheduler`, the hourly
  `yiggle:hive:purge-uploads` runs from the `scheduler_yiggle_hive` transport, so its cron line can go. The command
  stays for running by hand and for hosts without the scheduler.
- **Requirements:** `symfony/rate-limiter`.

#### Fixed

- **Condition settings of a field, a field in a repeatable group and an option** have a title in the admin instead of
  a translation key, and the forms list's *ID* column has a name.
- **A date answer** no longer stops the plain-text part of a mail from being built.
- **`yiggle:hive:check`** counts the bundle migrations under `Yiggle\Hive\Migrations` too, so it no longer reports
  them as executed while the 0.6 or 0.7 migration still has to run, and no longer reports the 0.4.2 baseline as
  missing on a database it skipped itself on.

## [0.6.0] - 2026-12-12

What changed since 0.5.0. The package is now `yiggle/hive-bundle` and every name follows; [UPGRADE.md](UPGRADE.md)
has the steps and every old name with its new one. The forms are stable; prices, payments, discount codes, VAT and
orders are experimental until 0.7 and off unless `commerce.enabled` is set.

### Forms

#### Added

- **Visual form builder** on the *Steps & fields* tab, instead of Sulu's block editor: steps as numbered cards,
  fields as cards with their type, *Required*, price and visibility rule in words, and the settings of the selected
  step or field beside them. Add fields from a searchable palette, drag or move steps and fields (also to another
  step), duplicate and delete them with a warning that names what depends on them, and build visibility rules as a
  sentence from earlier fields only. Repeatable groups show their fields nested. A problems bar lists what to fix
  before saving; the server refuses the same. Works by keyboard and with a screen reader.
- **Safe editing.** A field's name is made from its label and locked once the form has submissions (*Change anyway*
  names what depends on it). Saving a form someone else changed meanwhile is refused instead of overwriting.
- **Preview** of the saved form as visitors see it, inside a page of the site, also while it is a draft; it stores
  nothing and sends nothing. `preview.template` picks the page template.
- **Overview tab:** status, registrations against the maximum, closing date, the five latest submissions, warnings
  that link to where they are fixed, and one line per settings section.
- **Inbox** on the *Submissions* tab: people as cards, the chosen person's answers, costs, note and history beside
  them; views with counts, search on answers as editors read them, a filter panel and keyboard navigation.
- **Readable references** such as `K7M4-Q2XP` in mails (`{{reference}}`), the inbox, its search, the export and
  webhooks; existing submissions get one.
- **Follow up each submission** (per form, off by default): *Not handled yet*, a *To do* view and *Mark as handled*.
- **Cancel a registration** from the inbox: the record stays as *Cancelled*, its places are freed, an optional mail
  goes out and webhooks can receive `submission.cancelled`.
- **Submissions keep their questions:** mails, webhooks, the inbox and the export show an answer under the question
  the person saw, also after the form changed.
- **Summary on the thank-you step:** with *Show a summary on the final step* on, the visitor sees what they filled
  in, per step, above the receipt of a form that costs money; a free form shows the summary alone.
- **Places per option** and reservations while a payment is open (*12 of 50 taken, 3 awaiting payment*); a place can
  count each entry of a repeatable group, so a family of four takes four places.
- **Field type *Country*** in the visitor's language.
- **Permissions per form** (a *Permissions* tab) and **per task**: *Integrations*, *Payment*, *Shop settings* and
  *Export submissions* next to forms and submissions.
- **Webhooks** as the *Connections* section of *Settings*, each with its delivery log, a signed test message and a
  new secret on demand.
- **Forms in Sulu's admin search.**
- **Install without a recipe:** `bin/console yiggle:hive:install` imports the routes and registers the Stimulus
  controllers; the sender and Mollie settings read `YIGGLE_HIVE_*` environment variables, so no configuration file is
  needed.
- **Extension points:** form kinds (`#[AsFormKind]`, `make:hive-form-kind`) and option sources
  (`#[AsOptionSource]`, `make:hive-option-source`); see [Extending](docs/developer/extending/README.md).
- **Website accessibility:** after *Next* focus moves to the step title, a failed step lists its errors with links,
  and the default colours meet WCAG 2.2 AA.

#### Changed

- **Renamed to Yiggle Hive:** package, namespace, bundle class, configuration key, services, commands, Twig
  functions, templates, routes and URLs (`/_hive/…`), tables (`hive_*`), security contexts, CSS classes and
  translation domain. No old name keeps working; see [UPGRADE.md](UPGRADE.md#05-to-06-renamed-names).
- **Admin:** the *Details* tab is *Settings* and *Email Settings* is *Emails*, each one page with an index, a
  sentence per section and switches for optional settings; payment settings have their own tab. Adding a form asks
  only its title, and the *Integrations* and *Webhook log* tabs are gone. Yiggle Hive screens take the Yiggle Hive look
  while Sulu's navigation and lists keep theirs.
- **Status:** a form is *Draft* or *Online* instead of *Published* and *Enabled*, and a new form starts as a draft.
- **Webhooks** send payload version 2: `submission.reference` is the readable reference and the uuid moved to
  `submission.id`; headers are `X-Hive-*`. See [UPGRADE.md](UPGRADE.md#05-to-06-integrations).
- **Export:** *Reference* replaces *Reference ID*, renamed questions stay one column and cancelled registrations are
  left out unless asked for.
- **Admin API:** a `PUT` keeps the settings it does not send, and a form has `status` and `revision`.
- **PHP:** the entities are final and read-only to hosts; field types are built from parts; settings tabs and admin
  lists are PHP services; the `@api` surface is marked. See [UPGRADE.md](UPGRADE.md#05-to-06-php-code).
- **Stylesheet** `hive.css` sits in cascade layers, so a site's own CSS wins.
- **Requirements:** `doctrine/orm` 3.4 (DoctrineBundle 2.19 on version 2), `symfony/lock`, `symfony/intl`,
  `symfony/expression-language` and `cmsig/seal`; no longer `ext-iconv`. Symfony UX 3 and `doctrine/collections` 3
  are allowed next to UX 2 and collections 2, and `dragonmantank/cron-expression` needs 3.1 for the scheduler.

#### Removed

- The `objects` option and replacing the form or submission model; `BaseForm`, `BaseSubmission` and the factories.
- The options `payment` and `notifiers.payment`, deprecated in 0.5; use `commerce.payment`.
- The XML of the settings tabs, lists and forms (`config/forms/`, `config/lists/`) and `WizardFormAdminSectionInterface`.
- The Flex recipe.

#### Fixed

- A *Quantity × price* or number field with a minimum and maximum no longer fails on the website.
- A confirmation no longer shows as sent when the worker died before sending it, and a retry no longer mails your
  organisation twice.
- Spam and guessing limits hold when requests arrive at the same moment.
- Exporting many submissions no longer runs out of memory or time.
- Pages with a form no longer stay in the HTTP cache after the form changed.
- The nightly retention purge is no longer skipped when the scheduler runs from cron.
- Uploads of deleted submissions are removed once the deletion succeeded, also by the retention purge.
- Dates show as dates in the inbox, export, mails and webhooks; the export shows countries by name.
- *Send confirmation again* on the *Unconfirmed* list works again.
- Clicking a form selected in a page block opens it in the admin.
- The export refuses a date that does not exist or a period that ends before it starts.
- A refused save shows its reason in the admin; a visitor refused for sending too many forms sees why.
- Logs no longer hold visitors' IP addresses.
- The step progress bar has a name screen readers announce.
- The last step stays in the form's Turbo frame: a refused finish (a field, a sold-out place, a code) shows its errors
  in place with the error summary focused, and only a payment leaves the page, through the new `frame-exit`
  controller. A step answered without JavaScript shows as a page of the site (`theme.page_template`) instead of a
  bare form.
- Clicking *Submit* right after correcting a field no longer gets lost when the field's old error disappears.
- The container builds when `SuluAdminBundle` is registered before this bundle.
- `make:hive-field-type` writes the field type's name where the builder reads it, so a new type is named in the
  palette.

### Money (experimental)

Experimental until 0.7: it works and runs on live sites, but its settings and `@api` types may change in any
release.

#### Added

- **Prices decide whether a form costs money;** the *Payment* tab asks only how visitors pay: themselves (cash or bank
  transfer, the default) or online.
- **Orders** keep the lines a customer saw, so a later price change no longer alters receipts, mails, exports or
  webhooks. One order summary serves the receipt step, the payment retry page and the success page.
- **Shop settings** (*Yiggle Hive > Shop settings*): business details, tax and invoice numbering.
- **Tax** follows the seller's country and what is sold: tax categories with the rates of the seller's country or
  rates of your own, place-of-supply rules for EU VAT (tickets, services, goods, digital, online events), customers
  abroad and businesses with a VAT number, an optional VIES check, registrations in the UK, Norway and Switzerland,
  and a weekly comparison with the official EU rates. See [Tax](docs/user/tax.md).
- **Invoices and credit notes** behind their own switch, with gap-free numbers and a PDF when `dompdf/dompdf` is
  installed. See [Invoices](docs/user/invoices.md).
- **Refunds** from the inbox, partial or full, with a credit note and the webhook event `submission.refunded`. See
  [Refunds](docs/user/refunds.md).
- **Discount code series:** personal single-use codes made in one go, with *Add codes* and *Download codes*. Single
  and series codes share one list with its own menu item, and a single-use code is held while its payment is open.
- **Currencies keep their own decimals** (¥1,500, KWD 1.250).
- **Order line sources** (`#[AsOrderLineSource]`) add lines from a cart or a catalogue.
- A late payment never overbooks silently: the registration is marked *Over limit*.

#### Changed

- **Off by default:** a site that takes payments sets `commerce.enabled: true`.
- **Payment modes** are *Offline* and *Online*; the migration moves every form.
- **Price fields** store a tax category instead of a Dutch VAT percentage; the migration converts them.
- **Amounts** are named in minor units (`…Minor` instead of `…Cents`) in PHP, templates and webhooks.
- A choice with several priced options shows one receipt line per option.
- Payment providers store their reference with `recordCheckout()`.
- The Mollie provider works with `mollie/mollie-api-php` 3 and 4.

#### Fixed

- A price line whose answer equals the field's label shows the label once.
- The receipt beside the form stays in view while scrolling a long step.
- The live receipt follows a choice between priced options shown as buttons or cards.

## [0.5.0] - 2026-12-03

Changes since 0.4.2. Rebuild the Sulu admin and run `doctrine:migrations:migrate` after updating. `v0.5.0-rc.3` and
`v0.5.0-rc.4` were tagged as release candidates before this release.

### Added
- Visibility rules: a rule builder in the admin for steps, fields, repeatable row fields and choice options (operators include *contains*). Hidden fields appear live in the browser (`condition` Stimulus controller), skipped steps are left out of navigation and progress, "Finish" replaces "Next" once no later step can appear, and hidden answers are discarded server-side.
- Field types: **Quantity (with price)**, **File upload**, **Text / image**, **Consent (privacy/terms)** and **Hidden value**; the date field gets an optional minimum and maximum age.
- Prefill via link: every input field can get a link name (`?package=gold`), validated by its field type and optionally locked for the visitor.
- Mail settings split into *Sender*, *Mail to us* and *Mail to the customer*, each with its own subject, text, on/off and "Show submitted data" switch; the mail to us gets `Reply-To` set to the customer.
- Mail variables (`{{field_name}}`, `{{reference}}`, `{{date}}`, `{{total}}`, `{{payment_status}}`, `{{form}}`, fallbacks such as `{{name|friend}}`, repeat blocks such as `{{#participants}} … {{/participants}}`) inserted with an *Insert data* button; values are HTML-escaped and admin text is never evaluated as a template.
- Mail content: optional cost overview per mail, receiver rules (*Only send if…*) and customer text blocks with their own rule.
- Mail branding: brand colour, logo and footer per site (`mail.brand_color`, `logo_url`, `footer_text`) and per form, design tokens under `mail.theme` (checked when the container is built), extra templates under `mail.templates`, a plain-text part and a *Send test mail to me* button.
- Status mails to the customer when a payment fails, is cancelled or is still open after a set number of hours, with a signed *Pay now* link; every mail type is sent at most once per submission.
- Optional commerce module (`commerce.enabled`, on by default) holding prices, payments, discount codes and VAT; with it off no payment services, routes, admin tabs, export columns or mail variables exist.
- VAT per price field (21%, 9%, 0%, exempt) with subtotal and VAT per rate on receipt, mails and export, and a currency per form (default EUR).
- Discount codes: an admin tab for percentage or fixed codes with validity period, maximum uses and form selection, and a discount code field on the last step.
- Payment history per submission: every attempt, retry and refund is kept, and the submission has its own status (submitted, awaiting payment, completed, cancelled).
- Payment result messages per form, a signed retry page for failed payments, refunds and a **fake** payment provider for local development and CI (`commerce.payment.fake.enabled`, on in debug mode).
- Capacity and closing date per form (maximum registrations, open until, message when full or closed) and places per choice option, with open payments holding a place for `capacity.reservation_minutes`.
- Submissions tab per form: paginated list with filters, detail view with answers, costs and history, *Mark as handled*, internal note, *Send confirmation again* and delete including uploads.
- Export dialog for Excel or CSV with filters on payment status, period, total and answers; the Excel file is written by the bundle (needs only ext-zip).
- Outgoing webhooks per form (new submission and/or payment succeeded) with an HMAC signature, delivered through Messenger, and a *Webhook log* tab (payload schema in `docs/user/building-forms.md`).
- Processing dashboard behind the `yiggle.dynamic_form_wizard_processing` permission: queue, consumer, failed messages, missing confirmations and open payments, with retry and delete (`processing.queue_transport`, `processing.failure_transport`).
- `yiggle:form-wizard:check` checks migrations, Messenger routing, transports and consumer, the Sulu admin build, upload storage, mailer and payment providers, and exits non-zero on a failure (`--strict` also on warnings) for deploy and CI scripts.
- Known misconfigurations (a synchronous bundle command routed to a Messenger transport, missing Sulu list metadata, Mollie without API key or with a localhost webhook) raise `Shared\Application\Check\Misconfiguration` naming the option and the fix, instead of a raw Messenger or provider error.
- Flex recipe 0.5 (`docs/recipe/0.5`): config under `commerce.payment` and post-install steps for migrations, admin build, Messenger routing and `yiggle:form-wizard:check`.
- Retention per form (3/6/12/24 months, forever or the site default `retention.months`), purged by `yiggle:form-wizard:purge` and, with `symfony/scheduler`, a nightly `yiggle_form_wizard` schedule; paid submissions can be anonymised instead (`retention.anonymize_paid`).
- `yiggle:form-wizard:personal-data <email>` finds, exports or deletes every submission containing an e-mail address.
- Spam protection without extra packages (honeypot, minimum time, rate limits under `spam_protection`) plus an optional Cloudflare Turnstile captcha per form.
- Published flag per form; unpublished forms are not rendered, submitted or previewed.
- Language per form (*Details* tab, empty = the default locale): mails, receipts, the test mail and webhook labels are rendered in the form's language, also from a Messenger worker (ADR 001).
- `{{ form_wizard('<uuid>') }}` and `<twig:FormWizard id="…" />` (with `symfony/ux-twig-component`) place a wizard outside Sulu content.
- Framework-agnostic markup: stable `yw-*` hook classes plus classes from `theme.classes`, and the options `theme.heading_level` and `theme.page_template`; the markup contract is in `docs/developer/extending/templates.md`.
- UX package metadata: the host only adds `"@yiggle/form-wizard-bundle"` to `assets/controllers.json`.
- Console: `debug:form-wizard`, `yiggle:form-wizard:validate`, `yiggle:form-wizard:purge-uploads` and, with `symfony/maker-bundle`, `make:wizard-field-type` and `make:wizard-payment-provider`.
- Sulu activity log and trash for forms: creating, changing, removing and restoring a form appears in the activity log; a removed form goes to Sulu's trash with its submissions and files kept, and is deleted for good only when the trash item is removed (ADR 004).
- Sulu references for forms: the *Insights* tab shows the form's activity and the pages, snippets and articles that embed it, and removing a form that is still embedded asks for confirmation first (ADR 004).
- Database migrations shipped with the bundle: a baseline for fresh installs and one upgrade migration from 0.4.2 (see UPGRADE.md).
- Extension points documented in `docs/developer/extending/`: replaceable form and submission entities (`objects.form`, `objects.submission`), `#[AsWizardFieldType]`, `#[AsPaymentProvider]`, completion gates, lifecycle mail types, admin form sections, list columns, captcha verifiers, personal-data sections and the read API `WizardFormProviderInterface`.
- Flex recipe 0.6 for `symfony/recipes-contrib` in `docs/recipe/`.

### Changed
- Source code is organised by context (`Form`, `Submission`, `Mail`, `Commerce`, `Webhook`, `Upload`, `Processing`, `Shared`); classes, templates, translation keys and admin JavaScript moved accordingly (tables in UPGRADE.md).
- Events live in `<Context>/Domain/Event` and are dispatched synchronously after the state they describe is saved; the list with payloads is in `docs/developer/extending/events.md` (ADR 002).
- Admin writes (create, modify, remove form) are messages on `sulu_message_bus`, flushed by Sulu's middleware like Sulu's own packages; `WizardFormAggregateUpdater` is `@internal` (ADR 003).
- The repository interfaces gained methods (`add()`, `remove()`, trash-aware finders); custom implementations must add them (UPGRADE.md, *Repositories*).
- Documentation is split into `docs/user/` and `docs/developer/` with a short README as entry point; the ADR log starts again at ADR 001.
- Database columns are snake_case and payment data lives in `fw_form_payment_settings` and `fw_submission_payment`; the upgrade migration converts a 0.4.2 database.
- Routes are imported through the `yiggle_form_wizard` route loader (`type: yiggle_form_wizard`).
- Sulu page templates point to `Submission\UserInterface\Controller\Website\WizardContentController::indexAction`.
- `WizardFormInterface` gained the getters and setters of every new form setting; extend `BaseWizardForm` in custom implementations.
- Templates: the step title is an `h2` (`theme.heading_level`), the default variant is `card`, there are no inline styles, and one `_receipt` partial serves sidebar, mobile and streams.
- Live validation keeps an empty `#{id}_errors` container per field and its streams use `update`; the Stimulus identifier is `field-validation`.
- Fields are ordered by position on the website.
- Yes/no answers are `TranslatableMessage` objects instead of `__trans__:` strings.
- Receipts carry currency and VAT and quantity lines no longer contain a currency sign.
- Payment provider webhooks answer an empty HTTP 200 for known and unknown transactions and HTTP 404 on a provider mismatch.
- Admin, export and submission data are protected by the Sulu contexts `yiggle.dynamic_form_wizard_submissions` and `yiggle.dynamic_form_wizard_processing`; grant them to your roles.
- Doctrine ORM 2 is no longer supported; ORM 3 with DBAL 4.5+ is required. Symfony 8 works with `doctrine/doctrine-bundle` 3.
- Public API: every class is either `@api` or `@internal`, and `@api` signatures expose only `@api` types. Newly `@api`: `SubmissionPaymentRepositoryInterface`, `FormPaymentSettingsRepositoryInterface`, `PaymentSettings`, `PaymentMode`, `ReturnUrlServiceInterface`, `InvalidWizardDefinition` and the bundle class; the async messages and `WizardContentController` by class name only. The receipt model, submission creation and the admin write messages are `@internal`.
- The bundle installs with Flex recipe 0.2, recipe 0.5 or no recipe: it registers its own migrations with DoctrineMigrationsBundle, and `enable_sulu` defaults to on only when `SuluAdminBundle` is registered (`true` without Sulu is a configuration error).
- New requirements: `doctrine/migrations`, `symfony/messenger`, `symfony/html-sanitizer`, `symfony/http-client`, `symfony/clock`, `twig/intl-extra`, `league/flysystem` and `league/flysystem-local`.

### Deprecated
- `yiggle_form_wizard.payment`: use `yiggle_form_wizard.commerce.payment`. Removed in 0.6.
- `yiggle_form_wizard.notifiers.payment`, written by Flex recipe 0.2: use `yiggle_form_wizard.commerce.payment`. Removed in 0.6.
- The class name `Yiggle\FormWizardBundle\Message\ProcessSubmission` stays deliverable for messages queued by 0.4.2. Removed in 0.6.

### Removed
- `WizardNotifierInterface`, `NotificationService` and the `yiggle_form_wizard.wizard_notifier` tag: listen to `WizardSubmissionCompletedEvent` or add a webhook.
- `EventBusInterface` and `SymfonyEventBus`: inject Symfony's `EventDispatcherInterface`.
- `WizardStepInterface`, `WizardFieldInterface`, `WizardStepFieldInterface` and their factories: use the `WizardStep`, `WizardField` and `WizardStepField` classes.
- `WizardCompletionInterface`, `WizardManager` and `CompleteWizardRequest`: dispatch the `CompleteWizard` message.
- `FieldValueMapperInterface`, `WizardMountResolverInterface` and the step, field and step-field repositories.
- Templates `components/wizard/_content.html.twig` and `_receipt_mobile_body.html.twig`.
- `WizardCompletedEvent`: 0.4.2 never dispatched it; listen to `WizardSubmissionCompletedEvent`.
- `WizardSubmissionRepositoryInterface::findOneByPaymentReference()`: use `SubmissionPaymentRepositoryInterface::findByProviderReference()`.
- The ADRs of 0.4.2 (`docs/adr/001..007`); they stay readable at tag `v0.4.2`.

### Fixed
- Choosing a retention period other than *Default* (3, 6, 12, 24 months or *Forever*) no longer fails on save with "This value should be of type null|string": the admin sends those choices as numbers.
- Templates under `templates/bundles/YiggleFormWizardBundle/` override the bundle templates again.
- Finishing a wizard through skipped steps keeps the answers of the last submitted step, so its prices are charged.
- The progress bar, stepper and step count follow visibility rules while the visitor answers, instead of catching up on the next step.
- Submitted empty steps and unticked receipt-preview checkboxes no longer restore stale session data.
- The host's Twig Intl extension is reused instead of registered twice.
- Payment return screens follow the provider status, payment initiation failures no longer show success, and failed payments can be retried on the same submission.
- Completed and refunded submissions are protected from stale payment status updates.
- A confirmation is not sent twice when `ProcessSubmission` is handled twice.
- A payment webhook and the customer's return arriving at the same moment complete the submission once, so a discount use and the completed webhook are no longer counted or sent twice.
- Uploaded files whose name contains `%` download again instead of failing.
- Mollie set up through an environment variable is only enabled when the variable holds a key; an empty `YIGGLE_FORM_WIZARD_MOLLIE_API_KEY` enabled it before.
- `yiggle:form-wizard:check` reports a Messenger transport whose table is missing and an empty default sender, instead of passing them.
- Installing from Packagist registers the bundle's Stimulus controllers in `assets/controllers.json` again; the package was missing the `symfony-ux` keyword Symfony Flex looks for.

### Security
- Signed payment return URLs sign the submission and expire after 24 hours; older links no longer complete a wizard.
- External `return_to` URLs can no longer redirect visitors away from the site.
- Editor HTML (success messages, step instructions, mail texts, text/image fields) is sanitized; signed-URL debug logging is removed.
- Sulu permissions are enforced on form administration, submissions and exports.
- Payment webhooks verify the provider of the transaction.
- The payment retry page only accepts a POST from its own site.
- Text inputs have a server-side maximum length, repeatable groups a row limit (`limits.max_repeatable_rows`, 50) and upload fields a file count limit.
- CSV and Excel exports are protected against formula injection.
- Webhooks only call public https addresses, checked on save and after DNS resolution on send.
- The live receipt counts unknown discount codes against the same attempt limit as the form step, so codes cannot be guessed through it; the discount field refreshes the receipt when the code is finished, not on every keystroke.
- Answers inside a repeatable group block in a mail text are no longer read as `{{variables}}`.
- CSV exports also neutralise the full-width formula characters `＝＋－＠`.

## [0.4.x] - 2026-03-23 to 2026-04-01

### Changed
- 0.4.0: mail notifications and the CSV export share one field value mapper, so both show answers the same way.
- 0.4.0: repeatable group rows are validated in the browser; phone fields check their format.

### Fixed
- 0.4.1: dropdown options with the values `1` or `0` are no longer shown as yes/no.
- 0.4.2: CSV export of submissions.

## [0.3.x] - 2026-03-17 to 2026-03-19

### Added
- 0.3.5: live field validation while the visitor types.

### Changed
- 0.3.0: simpler wizard markup that is easier to override in templates; 0.3.1 and 0.3.2 adjust the styling.
- 0.3.6: simpler mail templates.

### Fixed
- 0.3.3, 0.3.4: responsive notification mails and repeated values in mail text.

## [0.2.3] - 2026-03-16

### Fixed
- Array to string conversion in the CSV export; mobile receipt layout.

## [0.2.0] - 2026-03-06

### Added

- `WizardReceiptInterface` for decoupled receipt handling
- `NotificationDispatcherInterface` for internal notification dispatching
- `WizardSubmissionCreatorInterface`
- `WizardPaymentInitiatorInterface`
- Translated CSV export headers
- UTF-8 BOM support for Excel compatible CSV exports

### Changed

- Refactored CSV export implementation to use explicit field mapping
- Improved testability of application services
- Clarified public API boundary across the bundle
- Marked internal classes with `@internal`

### Fixed

- Duplicate notification emails after submission completion

### Removed

- `WizardNotificationListener` in favor of a single Messenger-based processing pipeline

## [0.1.0] - 2026-03-05
- Initial release with basic form wizard functionality.
