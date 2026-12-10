# Changelog

All notable changes to this project will be documented in this file. Upgrade steps and the full list of renamed
classes, templates, translation keys and configuration options are in [UPGRADE.md](UPGRADE.md).

---

## [0.7.0] - Unreleased

## [0.6.0] - Unreleased

Changes since 0.5.0, now as `yiggle/hive-bundle`. Back up the database, then run `doctrine:migrations:migrate` and
rebuild the Sulu admin after updating; [UPGRADE.md](UPGRADE.md) has every step. The `@api` surface is marked (ADR 005);
from 1.0 on it only breaks in a major release.

### Added
- Settings screens drawn by Yiggle Hive itself as one document with an index (ADR 024): `GET /admin/api/hive/settings-schema/{screen}` describes a screen's sections and fields, and the admin view `yiggle_hive.settings_document` renders them with a save state, undo, errors beside their field and Sulu's leave warning.
- The form *Settings* tab is one page with an index (ADR 024): every part open, its sentence updated while you type, *Changed* and *Error* marks, notes beside settings with a consequence (keeping answers forever, a closing date that has passed), places taken under the maximum, and *Advanced* and *Connections* under *For administrators*. The overview's *Change* scrolls to the part. Without edit permission the page only reads.
- The *Emails* tab is the same kind of page: each mail's line says who receives it ("Mail to treasurer@… and 1 more", "Confirmation to the address in “Your email”"), a mail that reaches nobody is marked *Needs attention*, *Sender* and *Branding* are under *For administrators*, and *Insert data*, the mail preview and *Send test mail* work as before.
- Whether a form costs money follows from its prices (ADR 025): a price on a question, a fixed amount or order lines.
  The *Payment* tab then asks only *How do visitors pay?*: *Themselves, in cash or by bank transfer* (the default:
  prices, total and cost overview, the submission completes at once, nothing to set up) or *Online, when they send
  the form*. A form without prices says it costs nothing. Payment provider, texts while paying, payment mails and
  invoices only appear for online payment, and a form paid online cannot go online without a way of paying that is
  ready. The export shows the amounts of every form with prices. `PaymentMode` has the cases `Offline` and `Online`;
  the migration moves stored modes, see UPGRADE.md.
- The *Payment* tab is the same kind of page: *Do visitors pay?* is a choice between two cards, parts that only apply when visitors pay stay out until then, every part says how it stands while you type, and *Payment* or *Customers* is marked *Needs attention* when no way of paying is ready or the form lacks the VAT number or country field. The labels of the payment sentence (*Visitors*, *pay*, *via*) became standalone labels.
- The shop settings are the same kind of page with *Business details*, *VAT* and *Invoices*: *You charge VAT* is a switch with the VAT rates right below it, the next invoice number and the other sentences follow what you type, incomplete business details are marked *Needs attention*, and changing the bank account, VAT number, VAT status, VAT number check or invoice address says before saving who will be told.
- *Shop settings > VAT rates* adds a rate of any rate type, also one the official rates of your country lack, such as a second reduced rate: choose the *Rate type*, the rate in force is filled in, and price fields offer a new type from its start date (ADR 026). Rate types are named *Standard rate*, *Reduced rate*, *Second reduced rate* and *Zero rate* (NL *Hoog tarief*, *Laag tarief*, *Tweede laag tarief*, *Nultarief*).
- VAT follows the place of supply (ADR 027): what a form sells (`SupplyKind`: admission, service, goods sent, goods collected, digital; admission by default) decides whose VAT applies to a customer abroad. A ticket form charges the seller's VAT to everyone and never reverse charges; a service is reverse charged for EU businesses; goods sent and digital services charge the customer's VAT only when the seller says it is above the EU threshold of €10,000 or registered for OSS (`ShopSettings::isAboveEuThreshold()`, off by default). Source lines and options may give their own supply kind, order lines and invoice lines store it, and a VAT number is no longer asked for or checked where it cannot change the VAT.
- *Payment > Customers* asks *What do visitors pay for?* (a ticket or place, a service, products sent, products collected, something digital; a ticket by default), shown in the section's sentence. The shop settings ask whether you sell more than €10,000 a year across EU borders once a form sells products sent or something digital; until answered, a form's overview reminds you. Where a VAT number cannot change the VAT, the form no longer needs a VAT number field, the EU VAT register is not asked, and the Payment tab says it only goes on the invoice. The *Where are your customers?* help no longer claims the customer's VAT always applies.
- *An event or activity attended online, live-streamed* is a kind of sale of its own (`SupplyKind::VirtualEvent`): since 2025 a consumer in another EU country pays their own country's VAT from the first euro, and an EU business with a VAT number is reverse charged. The EU threshold question now asks about this calendar year or last and explains when the threshold applies. ADR 027 names the articles of the VAT Directive behind every rule and says no tax adviser reviewed them.
- The *Payment* tab notes, beside *Where are your customers?*, that a customer's country outside the EU may tax products sent, something digital or an online event, and that Yiggle Hive does not charge that tax.
- VAT outside the EU where the seller is registered (ADR 028): *Shop settings > VAT* asks in which of the United Kingdom, Norway and Switzerland you are registered for VAT once a form sells something digital to other countries (none by default). A customer there then pays that country's VAT on something digital (`TaxScheme::RegisteredOutsideEu`, `SellerTaxProfileInterface::registeredOutsideEu()`, `TaxQuestion::$sellerRegisteredOutsideEu`), with the rates bundled in `config/tax/rates-outside-eu.php`; the VAT line names the country. The *Payment* tab note for something digital points to the setting.
- Tax decisions in neutral terms (ADR 029): `TaxDecision` holds its rate in parts per million (`ratePpm`, so 8.875% fits) and a `TaxJurisdiction` (a country, optionally a subdivision such as `US-CA` and a locality) instead of a country; `TaxScheme` is `origin`, `destination`, `reverse_charge`, `zero_rated` or `exempt`. Order lines store `tax_rate_ppm` and `tax_jurisdiction`, invoices and webhook `vat` rows `jurisdiction`, and `Invoice::getTaxBreakdown()` replaces `getVatBreakdown()`.
- A weekly check of the official VAT rates (`commerce.tax_rate_check.enabled`, off by default): `yiggle:hive:tax-rates:check`, also on the `yiggle_hive` schedule, compares the rates with the European Commission's Taxes in Europe Database and shows every difference in the shop settings and on a form's overview. A different standard rate can be added with one click; a reduced rate that is none of the official ones names them. It never changes a rate, and a check that cannot reach the source changes nothing and shows on the *Processing* dashboard. Another source plugs in through `OfficialTaxRateSourceInterface`. Requires `ext-dom` and `ext-libxml`.
- Discount codes, series and series codes are edited on the same kind of page; the lists stay as they were. The kind of discount is a choice between two cards, and the forms a code is limited to are picked from the forms you may edit (`GET /admin/api/hive/forms?editable=true`). Saving a new code or series opens it, as before.

- `bin/console yiggle:hive:install` imports the routes and registers the Stimulus controllers, so the bundle installs without a Flex recipe; the setup check reports missing routes and controllers. The sender and Mollie settings default to the environment variables `YIGGLE_HIVE_DEFAULT_FROM_EMAIL`, `YIGGLE_HIVE_DEFAULT_FROM_NAME`, `YIGGLE_HIVE_MOLLIE_API_KEY` and `YIGGLE_HIVE_MOLLIE_WEBHOOK_URL_BASE`, so no configuration file is needed. See [Installation](docs/user/installation.md).
- Form kinds: a package can add its own kind of form with `#[AsFormKind]` and the new `FormKindInterface`. A kind decides which field types the builder offers, which steps every form of the kind keeps and whether its forms get their own admin menu item and list; `make:wizard-form-kind` writes a skeleton. Existing forms become the bundle's own kind `form`, and the *Forms* list shows only those. Adds a migration. See [Form kinds](docs/developer/extending/form-kinds.md).
- Option sources: a package can fill a *Choice with price* field's options, prices, VAT categories and the items they reserve from its own catalogue with `#[AsOptionSource]` and the new `OptionSourceInterface`; `make:wizard-option-source` writes a skeleton. Editors pick the list under *Options from* (only shown once a source is registered) and see its options read-only; they are never stored and every option is checked before use. `PriceItem` gets an optional `taxCategory`. See [Option sources](docs/developer/extending/option-sources.md).
- Order line sources: a package can add lines from outside the form, such as a cart, to the order of every form of one kind with `#[AsOrderLineSource('key', kind: '…')]` and the new `OrderLineSourceInterface`; `make:wizard-order-line-source` writes a skeleton. The bundle checks every line (`SourceLine`), prices it server-side, stores it on the order with its item and reserves its quantity through the availability; a source that fails or returns a bad line adds nothing. Reservations now hold the summed quantity when several answers or lines take the same item. Adds a migration. See [Order line sources](docs/developer/extending/order-line-sources.md).
- Availability per item with reservations: every place a submission takes of a form with a maximum or of an option with *Places* is stored in `hive_reservations`, held while its payment is open, confirmed when paid and given back at once when the payment fails, expires or is cancelled. Starting a payment again checks for a free place first and says "sold out" instead of sending the visitor to pay; a sold-out option names its step on the last step. The refund dialog offers *Release the place for someone else*, released once the refund is made. An option's *Places* in the form builder shows "12 of 50 taken, 3 waiting for payment". Stock kept elsewhere plugs in through the new `AvailabilityInterface`. `capacity.reservation_minutes` is now limited to one day. Adds migration. See [Availability and reservations](docs/developer/extending/availability.md)
- Refunds: payment providers can implement the new `RefundingPaymentProviderInterface` (Mollie and the fake provider do). Refunds are stored in `hive_refunds`, the amount is always worked out from the order lines, parallel or repeated requests refund once, and orders become *Partly refunded* or *Refunded*. Each refund gets a credit note for the refunded items, the new *Mail when money is refunded* on the *Payment* tab (off by default; it links to the credit note) and the webhook event `submission.refunded`. A full refund in the provider's dashboard is still picked up. `OrderRefundedEvent` is now dispatched for every refund, partial ones included, and carries the `Refund`. Adds a migration. See [Payment providers](docs/developer/extending/payment-providers.md#refunds).
- Refund dialog in the inbox: *Refund money…* in a paid person's *Payment* block refunds everything that is left or chosen lines, shows the amount the server works out before you confirm, and only appears for editors with edit on the payment permission (per form) when the payment provider can refund. The pane shows refunded lines, the total refunded and refunds on their way; connections get an *Also when money is refunded* checkbox. See [Refunds](docs/user/refunds.md).
- Invoices and credit notes: the *Payment* tab asks *Send an invoice?* (off by default; it cannot be turned on while business details are missing). A paid order then gets an invoice with a gap-free number from the shop settings' format, and a payment refunded in full gets a credit note. Each is an immutable snapshot of seller, customer, lines and VAT per rate (`Invoice`, events `InvoiceIssuedEvent`, `CreditNoteIssuedEvent` and `OrderRefundedEvent`). Adds a migration. See [Invoices](docs/user/invoices.md).
- Invoices in the rest of the bundle: the export gets *Invoice number* and *Credit note number* columns, the webhook `submission.invoiceNumber` and `submission.creditNoteNumber`, personal data requests an `invoices` section, and invoice numbers are found in Sulu's admin search. Retention keeps a submission with an invoice as a record without answers for `commerce.invoices.keep_years` (default 7) through the new `SubmissionRecordHoldInterface`; invoices themselves are never deleted. See [Invoices](docs/user/invoices.md#keeping-invoices).
- Invoices reach the customer and the inbox: the confirmation mail links to the invoice (`invoiceUrl` in the mail context, a signed link that expires after 30 days), the inbox pane lists invoices and credit notes under *Documents* with *Download*, and `InvoiceRendererInterface` renders them from the overridable `commerce/invoice/invoice.html.twig`, as PDF when `dompdf/dompdf` is installed (suggested).
- VAT number check: a customer's VAT number must be in the format of the country that issued it, and only a number of
  the customer's own billing country is reverse charged. The shop settings can also check numbers in the EU VAT
  register (VIES), off by default: an unknown number stops the step, and when the register cannot be reached the order
  goes through with VAT and shows "VAT number still to be checked". Checks are cached and limited per IP address
  (`spam_protection.max_vat_checks`, default 10). The setup check on a form selling to EU businesses suggests turning it
  on. Adds a migration. See [Checking customers' VAT numbers](docs/user/shop-settings.md#checking-customers-vat-numbers).
- Who buys and where: the *Payment* tab asks *Who buys?* (consumers, consumers and businesses, businesses) and *Where
  are your customers?* (own country, also other EU countries). Consumers in another EU country pay their country's VAT
  and businesses there with a VAT number are reverse charged, from the answers to the fields *Used for* billing country,
  company name and VAT number. The order keeps that customer tax profile (`Order::getCustomer()`), and the *Overview* tab
  warns when a needed field is missing. Existing forms keep selling to consumers in your own country. Adds a migration.
  See [Who buys and where](docs/user/building-forms.md#who-buys-and-where).
- Field type *Country*: every country in the visitor's language with the EU member states first, stored as its two-letter code and shown by name in mails, exports and the submission view; conditions and export filters offer the countries as a list. With payments on, a country or text field can be *Used for* the billing country, company name or VAT number (one field each); the problems overview and the server reject a second field with the same use. Adds `symfony/intl` as a direct dependency.
- Shop settings: *Yiggle Hive > Shop settings* (own permission `yiggle.hive.shop_settings`, granted by the migration to every role with payment access, apart from payment so editors of one form cannot change the bank account of all invoices) holds the business details, whether you charge VAT, and the invoice number format with a live preview, for the whole installation. IBAN and VAT number are checked on the server, every change is listed on the *Activity* tab with old and new values, and a change to the bank account, VAT number, VAT status or invoice address is mailed to the invoice address. The seller country and VAT status replace the fixed Dutch seller that charges VAT, which stays the default until the settings are saved. A collapsed section in an `AdminFormInterface` form now gets its toggle and summary, as on a settings tab. See [Shop settings](docs/user/shop-settings.md).
- VAT rates in the shop settings: the rates of the seller's country per kind of VAT, official or *set by you*, with *New rate from a date* (0–100%, from today on). A rate in force cannot be changed or removed; one that has not started can be removed. Every change is logged and mailed to the invoice address. A form that takes payments shows the shop setup check on its *Overview* tab: missing business details, an official rate you override, and an official rate change within 60 days. See [Shop settings](docs/user/shop-settings.md#vat-rates).
- Submissions: the payment status is a coloured badge in the list (new column *Payment status*) and in the submission detail. The admin's shared UI kit gets `MoneyText`, `StatusBadge` and `ConsequenceDialog` for the money screens that follow.
- Order summary on the website: the receipt step, the payment retry page and the success page share one server-rendered summary with lines, discount, subtotal, VAT per rate (with the country for a consumer in another EU country) and a "VAT reverse-charged" note. Amounts follow the form's language, and a visitor who comes back to a changed price is told so. Overridable Twig blocks are listed in [Templates and styling](docs/developer/extending/templates.md#order-summary).
- Orders with stored lines: a submission with a price places an order whose lines keep the description, quantity, unit price, discount share, VAT and source of each price. Receipt page, mails, exports, webhook payloads and the submission detail read these lines, so changing a price or deleting an option later no longer changes what a customer paid. Submissions placed before this update still recalculate. The order follows the payment (*placed*, *paid*, *cancelled*) and announces `OrderPlacedEvent` and `OrderPaidEvent`.
- Visual form builder, prices: on a form with orders, the settings of a field with a price say that a change applies to new orders and how many earlier orders keep the price they paid. `GET /admin/api/hive/forms/{id}/field-usage` also reports the number of orders; the `fw_builder` tag of a field type gets a `priced` attribute.
- Visual form builder: the *Steps & fields* tab shows the steps, the fields of the selected step and a settings panel side by side.
- Visual form builder, steps: add a step after the selected one, edit its title and instruction, reorder steps by dragging or with *Move up* / *Move down*, and delete a step after a confirmation that names the fields and visibility rules it affects. A form keeps at least one step.
- Visual form builder, field palette: *Add field* opens a searchable list of field types, grouped as *Basic*, *Choices*, *Prices*, *Text & media* and *Advanced*, each with an icon. Field types choose their icon and group with the optional `FieldTypePresentationInterface`; custom field types without it are listed under *Advanced*.
- Visual form builder, fields: add a field below the selected one or at the end of the step, reorder fields by dragging or with *Move up* / *Move down*, move a field to another step by dragging it onto the step or with *Move to step*, duplicate a field and delete it after a confirmation that names the visibility rules, mails and prefill link that use it. A move warns when a visibility rule would point to a field that no longer comes earlier.
- Visual form builder, field settings: selecting a field shows its settings, grouped as *General*, *Options*, *Mail* and *Advanced*, with the same inputs as the block editor, including those of custom field types. The type of an existing field cannot be changed; settings the editor does not know are kept on save.
- Visual form builder, field names: a new field's name is made from its label and shown under *Advanced* as *Name in export and links*. Once the form has submissions a saved name is read-only; *Change anyway* lists the submissions, visibility rules, mails, prefill link and webhooks that depend on it. The new admin endpoint `GET /admin/api/hive/forms/{id}/field-usage` (form view permission) reports the submission count per field and the number of webhooks.
- Visual form builder, visibility rules: the settings of a field and of a step offer *When to show this field?* and *When to show this step?* with the same condition editor as the block editor, only offering fields that come earlier, also after moving. Fields and steps with a rule show an *Only visible under conditions* badge, or a warning when a rule uses a field or option that no longer comes earlier.
- Visual form builder, repeatable groups: a group shows its fields nested inside it, with *Add field to group* offering only the field types allowed in a group. Fields in a group can be reordered with *Move up* / *Move down*, duplicated, deleted and edited in the settings panel, including their visibility rules within the row. Minimum and maximum rows and *Show this option if…* on choice options are edited in the panel of the group and the choice field.
- Visual form builder, problems overview: a bar above the steps lists what to check before saving (empty steps, fields without a label, duplicate names, rules pointing to deleted fields or options, required fields whose rules contradict each other, groups without fields), each linked to its step or field. A save the server refuses is listed there too. `InvalidWizardDefinition` takes an optional `stepId`, `fieldId` and `row`, which the 422 response returns as `location`.
- `yiggle:hive:validate` also reports empty steps, fields without a label, repeatable groups without fields and required fields whose visibility rules contradict each other.
- Editing a live form safely: the builder notes when a published form has submissions, and a save on any form tab that started from an older version of the form is refused with "Someone else changed this form" instead of overwriting the other editor's changes. The form admin API returns `revision`; a `PUT` with an older one answers `409`.
- Preview from the builder: *Preview* on the *Settings* and *Steps & fields* tabs opens the saved form in a new tab as visitors see it, also when unpublished, marked *Preview*. Finishing a preview stores no submission and sends no mails, payments or webhooks. A new admin endpoint `GET /admin/api/hive/forms/{id}/preview-link` (form view permission) returns a signed link to the website route `/_wizard/form-preview/{id}`; theme hook `preview_banner`.
- Builder keyboard and screen reader support: after adding, moving, duplicating or deleting a step or field, keyboard focus stays on the item you work on instead of jumping to the top of the page, every change is announced to screen readers, focused buttons get a visible outline, and the field type search has a label.
- Screen readers hear the step change: after *Next* or *Previous* focus moves to the step title and "Step 2 of 3: title" is announced. A failed step shows a list of its errors above the fields, each linking to its field, and focus moves there; the list also shows without JavaScript. New Stimulus controller `step-focus` (Flex adds it to `assets/controllers.json`), template `_error_summary.html.twig` and theme hooks `error_summary`, `error_summary_title`, `error_summary_list`, `error_summary_item`.
- Visual form builder on large forms: opening, selecting and reordering stay fast with hundreds of fields, because visibility rule checks and the problems overview are computed once per change instead of on every click.
- Upgrade safety: CI upgrades a real 0.5.0 database and a 0.4.2 database to this version on MySQL 8.0 and MariaDB 10.11. Every form is then saved unchanged in the admin and submitted on the website, and existing submissions, payments, mails and webhook attempts must stay byte-identical.
- Fresh-install safety: a nightly CI job installs the bundle into a clean Sulu 3 skeleton by following the installation guide step by step, builds the admin, runs `yiggle:hive:check`, and creates, publishes and submits a form; a failure opens an issue for the maintainer.
- Backward-compatibility check: `composer bc-check` and a CI job compare the `@api` surface with the latest 0.5.x release; every break since then is listed in UPGRADE.md.
- Settings sections can say how they stand in one sentence: the optional `FormSettingsSummaryInterface` returns a `SettingsSummary` (an `admin` translation key and its parameters), and `FormSettingsSections::summaries()` collects them per tab within the user's permissions. The bundle's *After sending*, *Privacy & security*, *Advanced*, *Connections*, *Sender*, *Branding*, *Texts while paying*, *Discount codes* and *Payment mails* sections have one ("Answers kept 12 months · captcha on"), in English and Dutch. `WebhooksSection` now takes the webhook attempt repository.
- Rarely changed settings sections start closed and show their summary sentence with *Change* / *Close*: *Privacy & security*, *Advanced*, *Connections*, *Sender*, *Branding*, *Texts while paying*, *Discount codes* and *Payment mails*. A section opens itself when a save is refused for one of its settings. Host sections opt in with `SettingsSectionBuilder::collapsed()`; the form resource carries the summaries under `_summaries`, and payload keys starting with `_open_` are reserved for the section toggles and never stored.
- An existing form opens on a new *Overview* tab: status, registrations against the maximum, closing date, the five latest submissions (only with submissions view), warnings that each link to where they are fixed (draft, no questions, problems in the steps, no receivers for the mail to your organisation, closing date passed, all places taken, payment without a provider) and one summary line per settings section with *Change*. New admin endpoint `GET /admin/api/hive/forms/{id}/overview` (form view permission). See [Form overview](docs/user/form-overview.md).
- Series of discount codes: *Yiggle Hive > Discount codes*, choice *A personal code per person*, makes up to `commerce.discount_codes.max_codes_per_run` (10 000) unique single-use codes at once, with an optional start such as `SPRING-` and no look-alike characters. Changing a series changes all its codes; *Add codes* adds more in the same style, one code can be switched off on its own, the *Codes* tab shows which codes are used and on which registration, and *Download codes* gives a spreadsheet for a mail merge. Covered by the existing payment permission. New admin endpoints under `/admin/api/hive/discount-code-series` (payment view/edit) and `GET /admin/api/hive/discount-codes?series=`.

- Forms in Sulu's admin search: searching finds forms by title and opens their edit view, for users with access to
  forms. Trashed forms are left out. Run `bin/adminconsole cmsig:seal:reindex --index=admin` once to index existing
  forms; see [UPGRADE.md](UPGRADE.md).
- Deleting a discount code, a discount code series or a failed background message now shows in Sulu's activity log.
- Permissions per form: a *Permissions* tab on a form limits it to some roles, and with it its submissions, file downloads, exports and webhooks, in lists and by direct address. Forms without permissions of their own behave as before; the tab needs the new *Security* permission on `yiggle.dynamic_form_wizard`. See [Permissions per form](docs/user/form-permissions.md).
- Permissions per form cover discount codes and code series: one limited to a form a role may not access is left out of the lists and refused by direct address, including the series download. Codes valid for every form are unchanged.
- Security guardrails that fail the build (ADR 006 *Enforcement*): PHPStan requires literal query text for Doctrine query builders, connections and `createQuery`; tests fail on a new `|raw` in a template or an `innerHTML`-style sink in the JavaScript; CI runs `composer audit`, `npm audit` on the admin build and a nightly OWASP ZAP baseline scan; Dependabot and a `SECURITY.md` with the private reporting channel.

### Changed
- Commerce is split into the contexts it was made of, `Pricing`, `Discount`, `Tax`, `Payment` and `Ordering`, and the mail and webhook contexts are one context `Notification` (ADR 031). PHP namespaces, the bundle's template paths (`pricing/…`, `payment/…`, `ordering/…`, `notification/mail/…`) and the admin package folders change; the `yiggle_hive.commerce` switch, configuration, permissions, translation keys, tables and routes keep their names. Template overrides at an old path must move; see UPGRADE.md.
- **BC break:** no `@api` signature names an entity any more: orders, order lines, refunds, invoices and payment attempts reach hosts as `OrderInterface`, `OrderLineInterface`, `RefundInterface`, `InvoiceInterface` and `SubmissionPaymentInterface`, in events, repositories, `PaymentProviderInterface` and `InvoiceRendererInterface`. A payment provider types its attempt as `SubmissionPaymentInterface`.
- **BC break:** discount codes, code series and payment attempts change through intention methods too (ADR 035): `changeValidity()`, `activate()`, `deactivate()`, `limitUses()`, …; a code of a series refuses terms of its own. A payment provider stores its reference with `SubmissionPayment::recordCheckout($reference, $checkoutUrl)` instead of `setProviderReference()` and `setReturnUrl()`.
- **BC break:** forms, steps and fields change only through intention methods (ADR 035): `FormInterface` lost `setTitle()`, `setPublished()`, `setEnabled()`, `setKind()` and the other setters (`rename()`, `publish()`, `unpublish()`, … are `@internal`); a form's kind is set when it is created. Hosts read forms as before.
- **BC break:** a submission changes only through what happens to it (ADR 035): `SubmissionInterface` lost its setters; the bundle creates a submission for its form and records answers, price and return page while it is open, then completes it or holds it for a payment. Its answers no longer change once it is completed. Hosts read submissions as before.
- **BC break:** the entities are final and `@internal`; a host no longer replaces the form or submission model. The `objects` configuration, `BaseForm`, `BaseSubmission`, `FormFactoryInterface` and `SubmissionFactoryInterface` are gone; keep own data in an entity of your own keyed by the form or submission uuid. Requires `doctrine/orm` 3.4 and DoctrineBundle 2.19 or 3, with native lazy objects. See UPGRADE.md.
- **BC break:** a field type is built from parts (ADR 034): `FieldTypeHandlerInterface` is the sum of `FieldTypeDefinitionInterface`, `WebsiteFieldTypeInterface` and `AdminFieldTypeInterface`, and a price is a part of its own, `Pricing\Domain\FieldType\FieldPriceInterface`, registered with `#[AsFieldType]` under the same key. `DisplayOnlyFieldTypeInterface`, `FieldTypePresentationInterface`, `AdminComplexityAwareInterface` and the four price and receipt interfaces are gone; `PriceItem` moved to `Pricing`. See UPGRADE.md.
- **BC break:** the core asks the money contexts instead of reading the commerce switch (ADR 033). `hive_commerce_enabled()` is replaced by `hive_costs_money(form)`; without payments the webhook payload leaves out `currency`, `totalCents` and `receipt` instead of sending `null`; `WebhookSubmissionFieldsInterface` is `WebhookPayloadContributorInterface` (`@api`, also for top-level sections); the admin config key `yiggle_hive.commerceEnabled` is gone. Hosts add webhook keys and export columns through `WebhookPayloadContributorInterface` and `SubmissionExportColumnsInterface`, both `@api`; see UPGRADE.md.
- **BC break:** types, Twig functions and makers are named in the domain language instead of after the form wizard (ADR 032): `WizardForm` is `Form`, `WizardSubmission` is `Submission`, `#[AsWizardFieldType]` is `#[AsFieldType]`, `WizardSubmissionCompletedEvent` is `SubmissionCompletedEvent`, `form_wizard()` is `hive_form()`, `yw_class()` is `hive_class()`, `make:wizard-field-type` is `make:hive-field-type`, `<twig:FormWizard>` is `<twig:HiveForm>`, and so on. The old names are gone without aliases. Tables, routes, form theme blocks, posted field names, CSS classes and template paths keep their names; see UPGRADE.md.
- One list for discount codes: single codes and series of codes share the *Discount codes* tab, newest first, and a search for a code also finds its series. *Add* first asks *One code for everyone* or *A personal code per person*; the *Series of codes* tab is gone and its old address leads to the list. New admin endpoints `GET /admin/api/hive/discounts`, `GET` and `DELETE /admin/api/hive/discounts/{id}` (payment view/edit, per-form permissions as before).
- Every Yiggle Hive screen takes its colours from the shared tokens: the builder and the processing dashboard no longer use colours of their own. Switches that are off and focus rings in the builder meet the 3:1 contrast of WCAG 2.2, the builder's empty steps and groups say what to add next, and the rename dialog speaks of connections and the *Emails* tab like the rest of the admin. Browser tests run axe on every screen.
- Findings of the screenshot round: choice cards (*Do visitors pay?*, the kind of discount) show their options again; the navigation says *Yiggle Hive* and the list *Forms*; the overview lists every *Needs attention* of the *Emails* tab, also a confirmation without an address question; new screens show errors only after saving or leaving a field; the empty inbox says what gets the first answers in and the empty discount code lists offer *Add*; the inbox shows the person's name from the new *Used for* choices *First name* and *Last name* (also without payments) and only the badges that set a row apart; *Active* on discount codes is a switch at the end of the form; the *Add* button of blocks sits left and long sender addresses wrap in the index. `SettingsSummary` takes an optional attention warning for the overview.
- Discount codes have their own menu item, *Yiggle Hive > Discount codes*, between *Forms* and *Shop settings*; the *Forms* list is a plain list again without tabs, and the old addresses `#/form-wizard` and `#/form-wizard/discount-codes` lead to the new lists. Settings pages with a single part (a discount code, a series of codes) use the full width without an index, and the empty inbox no longer draws an empty pane beside the list.
- The Flex recipe is gone (`docs/recipe/`); `yiggle:hive:install` does what it did. The default sender name is now *Yiggle Hive*. The permissions in *Settings > User roles* are grouped under *Yiggle Hive* (was *Form Wizard*); granted permissions stay as they are.
- **BC break:** the package is renamed to Yiggle Hive: Composer package `yiggle/hive-bundle`, namespace `Yiggle\Hive\`, bundle class `YiggleHiveBundle`, Twig namespace `@YiggleHive`. Update the package, `config/bundles.php` and the admin package path; a shipped Rector set renames your classes. The old names are gone without aliases; see [UPGRADE.md](UPGRADE.md#05-to-06-yiggle-hive).
- **BC break:** the rest of the names follow Yiggle Hive: configuration key `yiggle_hive`, service ids, parameters and tags `yiggle_hive.*`, translation domain and keys `yiggle_hive`, asset package `@yiggle/hive-bundle` with Stimulus identifiers `yiggle--hive-bundle--*`. None of the old names keeps working; rename the configuration key, service ids, parameters and tags, the stylesheet path, the `controllers.json` key, the admin package and any translation overrides; see [UPGRADE.md](UPGRADE.md#05-to-06-yiggle-hive).
- The *Submissions* tab is an inbox: people on the left (e-mail address, amount, time, status, *To do*), the person you pick on the right with answers, costs, history, *Mark as handled* and the internal note. Filter chips with counts (*Everything*, *To do*, and with payments *Awaiting payment* and *Refunded*), search, *Load more*, keyboard navigation (↑/↓, Enter, Escape) and the selection in the address. *Download list* moved there from the *Settings* toolbar; *Send confirmation again* and *Delete* act on the selected person. The list response adds `counts`, `form.published` and per row `amount`, `currency` and `submissionStatus`, and accepts `chip`. Columns added with `SubmissionListColumnInterface` are no longer shown; see [UPGRADE.md](UPGRADE.md).
- The inbox pane shows the person in blocks: notices (payment not finished or failed, VAT number still to be checked), answers, *Payment* with the stored order lines, discounts, VAT per rate, total and how it was paid, documents and history. The payment block comes from the order as placed, so a later price change does not alter it. The detail response (`hive_submissions_detail`) returns `reference`, `status` and an ordered `sections` list instead of `overview`.
- The inbox pane header holds *Mark as handled* (saved on tick), the internal note, *Send confirmation again* and *Delete*, each only with its permission; the inbox toolbar keeps only *Download list*. Blocks in the pane can carry their own buttons, which post only to Form Wizard admin routes their context allowlists. After an action the person stays selected and their list row updates in place; the detail response adds `row` and per section `actions`. The admin translation keys `yiggle_form_wizard.submission.detail.*` and `yiggle_form_wizard.submission.resend.*` moved to `yiggle_form_wizard.submission.inbox.detail.*` and `yiggle_form_wizard.submission.inbox.resend.*`.
- VAT on price fields is a category instead of a Dutch percentage: *Standard rate (21%)*, *Reduced rate (9%)*, *Zero rate (0%)* or *No VAT*, plus *Second reduced rate* where the seller's country or the shop settings give it a rate. The percentages shown and charged come from rates per EU country with the date they apply from, shipped with the bundle, so a rate change by law needs no editing of fields; order lines store the decided VAT (category, rate, country, scheme) and keep it. Existing forms calculate the same totals. Webhook `vat` rows add `category`, `country` and `scheme`. New migration `Version20261206120000`; developers can replace the rules through `TaxRateResolverInterface` (ADR 021). The category, scheme and decision are `@api` types in `Shared\Domain\Tax` (`TaxCategory`, `TaxScheme`, `TaxDecision`), so forms, the catalog and the shop share them (ADR 026).
- Receipts list each selected option of a priced choice field on its own line instead of one line with the labels joined; totals are unchanged.
- Form settings use switches for optional values: *Limit the number of registrations*, *Close the form on a date* and *Send people to another page after sending* show their value only when on, and turning one off clears it. *Send a mail to your organisation* and *Send a confirmation to the person who filled in the form* replace the negative *Do not send …* checkboxes. A switch that is on without a value is refused with a message naming what to fill in; the 422 response returns the setting as `property`. Stored values do not change.
- Form tabs follow the work: an existing form opens on *Steps & fields* (was *Wizard Steps*), then *Settings*, *Emails*, *Payment* and *Submissions*: everything of one task on one tab. *Add* asks only for the title and then opens *Steps & fields*.
- The *Details* tab is now *Settings*, grouped as *General*, *Registering*, *After sending*, *Privacy & security*, *Advanced* and *Connections* (the webhooks, only with the integrations permission), each with a help line. Stored values and the admin API do not change; see [UPGRADE.md](UPGRADE.md).
- Payment settings moved from *Settings* to their own *Payment* tab, registered by the payments module only when it is enabled and you may edit forms and payment: the payment as one sentence (*Visitors pay an amount of … via …*), currency and cost overview, *Texts while paying*, *Payment mails* (failed payment and reminder, moved from *Emails*) and *Discount codes* with a button to the codes list. Stored values and the admin API do not change; see [UPGRADE.md](UPGRADE.md).
- Webhooks are the *Connections* section of *Settings*, replacing the *Webhook log* tab (its address forwards there, as does `/integrations`). Each webhook is a card that reads as a sentence (*Send the answers to … when …*) and shows its last delivery and earlier ones. *Send test message* posts a signed example submission (header `X-Form-Wizard-Test: 1`) with the same address rules as real deliveries and shows the result; *Advanced* shows the secret masked, with *Copy* and *New secret*. New admin endpoints, with the integrations permission: `GET /admin/api/hive/forms/{id}/webhook-deliveries` (view), `POST …/webhooks/{webhookId}/test` and `POST …/webhooks/{webhookId}/secret` (edit). Stored webhooks and the payload do not change; see [UPGRADE.md](UPGRADE.md).
- The *Email Settings* tab is now *Emails*, grouped as *Mail to your organisation* (switch, receivers, subject, text, copy and receipt), *Confirmation to the person who filled in the form*, *Payment mails* (with payments only) and *Advanced* (sender and look of the mails), each with a help line. Preview and test mail are unchanged; stored values and the admin API do not change.
- Visual form builder layout: steps are numbered tabs above the builder. Under the open tab, the step itself and its
  fields are on the left and the settings of the selected step or field on the right, headed with what they belong
  to and kept in view while scrolling. Larger text and buttons, arrow-key navigation between step tabs.
- The visual form builder is the default editor of the *Steps & fields* tab (`yiggle_form_wizard.admin.form_editor` defaults to `builder`). Existing installs get it after upgrading and rebuilding the Sulu admin, without config changes; stored forms and submissions do not change. Set `form_editor: blocks` to switch back; see [UPGRADE.md](UPGRADE.md).
- The visibility rule of a field in the block editor is titled *When to show this field?* (was *When to show?*).
- A step field moved to another step keeps its uuid and settings on save. `Step::removeStepField()` no longer deletes the step field through orphan removal; see [UPGRADE.md](UPGRADE.md).
- **BC break:** every form settings section is a `FormSettingsSectionInterface` service (ADR 016), for the bundle and for hosts alike. The tabs use the form keys `fw_form_settings`, `fw_form_emails` and `fw_form_payment`; the XML files `fw_form_details.xml`, `fw_form_email.xml` and `fw_form_payment.xml`, host XML for those tabs and `WizardFormAdminSectionInterface` are gone. Editors see the same screens; stored values, the admin API and the database do not change. See [UPGRADE.md](UPGRADE.md).
- **BC break:** every admin list and the forms that are not settings tabs (add form, steps, discount code) are built in PHP as `AdminListInterface` / `AdminFormInterface` services (ADR 016); `config/lists/`, `config/forms/` and `CommerceSubmissionListMetadataVisitor` are gone, and host XML with a bundle key is not read. Columns, filters and fields stay the same. See [UPGRADE.md](UPGRADE.md).
- Form admin API: each settings section now reads and saves its own values. A `PUT` without a settings key keeps its stored value; before, texts that were not sent were cleared. Send `null` to clear one. A value of the wrong type, or a mail receiver without a valid email address, answers 422 with a readable message. The admin sends every key, so editors see no change.
- Settings tabs use the width and say less: *Privacy & security* sits next to *Advanced* and the mail *Sender* next to the new *Branding* section, a switch shares its row with the value it turns on, units and empty states are in the labels (*Maximum number of places*, *Remind after (hours)*), and help text that repeated the label is gone. Settings sections can take a width with `SettingsSectionBuilder::colspan()`.
- A form has one *Status*, *Draft* or *Online*, instead of the *Published* and *Enabled* checkboxes; only *Published* had an effect. The forms list shows *Status* instead of *Enabled*. The admin API sends and accepts `status` (`draft`/`online`) and still accepts `published` and `enabled` on save, but no longer returns them; see [UPGRADE.md](UPGRADE.md). No database change.

- Permissions per task: new permissions *Integrations* (`yiggle.dynamic_form_wizard_integrations`), *Payment* (`yiggle.dynamic_form_wizard_payment`, with payments only) and *Export submissions* (`yiggle.dynamic_form_wizard_submissions_export`). Webhook secrets, deliveries, test messages, payment settings, discount codes and exports need them instead of the form or submission permission. A migration grants them to every role that had that access, so nobody loses it; see [UPGRADE.md](UPGRADE.md).
- With view but not edit on forms, *Steps & fields*, *Settings* and *Emails* open read-only, without *Save*, *Add*, *Delete* or *Send test mail*. The same applies per section to *Connections* without integrations edit; without integrations view it is left out.
- Single-use discount codes (a maximum of one use) are held for the visitor while their payment is open, for `capacity.reservation_minutes`, and freed when the payment fails, is cancelled or expires: two visitors paying at the same moment can no longer both get the discount. Another visitor sees the usual *This discount code is not valid*. A code that stops working between the last step and finishing is now refused with that message instead of being dropped from the price. New migration `Version20261203120000` (also prepares discount code series).
- Marking a submission handled, editing its internal note and deleting it now show in Sulu's activity log. A failing delete keeps the submission's uploaded files; they are removed only once the submission is deleted. **BC break:** `WizardSubmissionRepositoryInterface::remove()` no longer flushes; see [UPGRADE.md](UPGRADE.md).
- The public API is marked for 1.0 (ADR 005). Each extension point has its interface, attribute and base class in one namespace: `AsFieldType` and `AbstractFieldTypeHandler` are in `Form\Domain\FieldType`, `AsPaymentProvider` is in `Commerce\Application\Payment`. Interfaces marked `@use-only` (the form and submission models, factories and repositories, the payment lookups, `FormProviderInterface`, `ConditionEvaluatorInterface`, `SubmissionMailerInterface`) may gain methods in a minor release. **BC break:** steps, fields, step fields, the mail, availability and completion settings and the `FormInterface` methods that return or take them are now `@internal`; see [UPGRADE.md](UPGRADE.md).
- The bundle stylesheet sits in the cascade layers `yiggle.tokens`, `yiggle.base` and `yiggle.components`, so your own CSS wins without `!important`; the tokens you can change are listed on the new [Styling](docs/user/styling.md) page. Screen readers hear the new total when the receipt changes, amounts no longer jump, transitions stop for visitors who ask for less motion, and small buttons and links are at least 24 px high (`--yw-target-min`). **BC break:** a host rule that lost to the bundle's selectors before now wins; see [UPGRADE.md](UPGRADE.md).
- The default colours meet WCAG 2.2 AA contrast: the main button has dark text (`--yw-on-primary`), green text uses the new `--yw-primary-text`, and `--yw-danger` is a darker red (`#be123c`). The website controllers load lazily, so pages without a form load none of the bundle's JavaScript; existing installs keep the `fetch` value in their `assets/controllers.json` until they change it. The form runs under a strict Content Security Policy; see [Installation](docs/user/installation.md) for the importmap nonce.
- One database migration per release: 0.6 ships `Version20261215120000`, which takes a 0.5 database to 0.6 in one run (ADR 012). It has no `down()`; restore the backup to go back.
- **BC break:** the console commands `yiggle:form-wizard:*` and `debug:form-wizard` are `yiggle:hive:*` and `debug:hive`; update cron jobs and deploy scripts, see [UPGRADE.md](UPGRADE.md#05-to-06-yiggle-hive).
- **BC break:** tables, security contexts and admin API follow Yiggle Hive: `fw_*` tables are `hive_*` (one migration renames them with their keys), security contexts `yiggle.hive.*`, admin API paths `/admin/api/hive/`, admin route names, resource, list and form keys `hive_*`. The migration moves role grants, per-form permissions, activities, trash and page references; own queries, mappings or role setup that name the old ones need updating; see [UPGRADE.md](UPGRADE.md#05-to-06-yiggle-hive).
- The discount code download falls back to the same CSV as the submission export (UTF-8 mark, semicolons) where the server cannot write Excel, and both CSV files quote a backslash as plain text. The bundle needs `symfony/string` and no longer the `iconv` extension.

### Deprecated
- The section toggle of ADR 017 is retired now that every settings screen is one open page (ADR 024): `SettingsSectionBuilder::collapsed()` does nothing and triggers a deprecation (call `technical()` for a section meant for administrators), `isCollapsed()` always returns `false`, the `fw_section_toggle` field type draws nothing, and `FormSettingsSections::TOGGLE_PREFIX`, `toggleName()` and `SettingsMetadataFactory::TOGGLE_TYPE` are deprecated. Payload keys starting with `_open_` are still ignored. All are removed in 2.0. The overview's *Settings at a glance* shows the two new sentences as well.
- `FormInterface::isEnabled()` and `setEnabled()`: the value has no effect. They and the `enabled` column are removed in 2.0; see [UPGRADE.md](UPGRADE.md).
- The block editor (`yiggle_form_wizard.admin.form_editor: blocks`) triggers a deprecation; it is removed in 2.0 at the earliest.

### Fixed
- The export refuses a date that does not exist (such as 30 February, which became 2 March) and a period that ends before it starts; the export dialog says so beside the end date instead of downloading an empty file.
- A discount code or series whose end date lies before its start date is refused with a message, instead of being saved as a code that never works.
- A display-only field type of your own (`DisplayOnlyFieldTypeInterface`) no longer gets an empty column in the export; the export used to skip only the bundle's text block. Test mails and test webhook messages use the form's currency instead of always EUR.
- `yiggle:hive:personal-data --delete` no longer deletes a submission whose invoice the law requires to keep: like the retention purge, it keeps it as a record without answers, uploads and internal note. Uploads of deleted submissions are removed after the database change succeeded, also by the retention purge.
- A visitor refused for sending too many forms from one connection now sees why: the message shows on the step, also when the request is refused before the step is handled.
- The overview of a form that takes payment but sends no invoices no longer warns about missing business details in
  the shop settings; those are only needed for invoices.
- A mail that is skipped because neither the form nor the bundle has a valid sender address is logged as a warning
  instead of disappearing without a trace.
- Confirmation and admin mails name VAT rows as the order summary does: *VAT reverse-charged* with its note, and the
  country of another EU country's rate, instead of *VAT 0%* or a rate without its country.
- The overview only announces VAT rate changes and overrides for the kinds of VAT the form's prices carry, so a paying
  form without VAT on its prices shows no VAT warnings. *Business details* in the shop settings is only marked
  *Needs attention* while a paying form sends invoices.
- The nightly retention purge of the `yiggle_hive` schedule no longer gets skipped when the scheduler worker runs
  from cron: the schedule keeps its last run in the app cache and catches up once, under a lock.
- An inbox row shows the first e-mail answer when the form sends no confirmation, instead of *Without e-mail*, and
  no longer reports a confirmation as sent that had nobody to go to.
- *Latest submissions* on the form overview names each person (name, else e-mail address) and opens that person in
  the inbox; it showed only a date and a status.
- A price line whose answer reads like the field's label shows the label once (*Lunch*, not *Lunch: Lunch*), on the
  receipt, in the mails, the inbox and on invoices.
- The history of a submission no longer says *Confirmation sent* or *Mail to your organisation sent* when the form
  had no e-mail address or receiver to send it to, or had that mail turned off.
- The inbox shows the person's name on forms without fields *Used for* the first or last name, such as forms
  built before 0.6: it takes text fields named for a name (`firstname`, `lastName`, `achternaam`, `naam`, …). It showed
  the e-mail address only.
- Date answers show as a date (17-05-1990) in the inbox, the export, the mails and the webhook display value;
  they showed as `date: 1990-05-17 00:00:00.000000; timezone_type: 3; …`. New submissions store the date as
  `1990-05-17`; submissions stored before are read as they are. The export now shows a country by its name, like the
  inbox.
- Inbox search ignores upper and lower case, finds names with letters such as *ë* on MySQL and MariaDB, and matches
  every word on its own, so *Anna de Vries* finds a first and last name asked in separate fields. It only found an
  exact match of the case and of the whole text.
- Searching the inbox and moving through it with the arrow keys work again in the browser; both stopped with an
  *Illegal invocation* error.
- The inbox pane shows the entries of a repeatable group, such as participants, as one block per entry with a label
  and value per field; empty fields are left out. It showed the group's raw layout data before.
- Clicking the form selected in a page block opens that form in the admin; it pointed to a view that does not exist.
- Settings screens (discount codes, code series, form and shop settings) re-check a field once it is filled in, so *This field must have a value* no longer stays after you fill it in and saving works.
- The form overview shows its *Needs your attention* warnings and *Latest submissions* again; they stayed empty because the loaded data became a deep MobX observable whose lists are no arrays.
- The shop settings and the places shown under a choice option in the builder no longer render a blank admin page: components with React hooks are no longer wrapped in Sulu's mobx-react 5 `observer()`.
- *Send confirmation again* on the processing dashboard's *Unconfirmed* list works again; the admin no longer throws that the toolbar item is not registered.
- `yiggle:hive:check` no longer warns about the old configuration key `yiggle_form_wizard` when no file uses it.
- The CSV download of a discount code series (used without PhpSpreadsheet) now guards every cell against spreadsheet formulas, like the submissions export.
- Logs no longer hold visitors' IP addresses: the payment webhook leaves it out, and spam and rate-limit warnings log the network only (last part zeroed).
- The receipt beside the form stays in view again while scrolling a long step on wide screens; the card no longer clips it with `overflow: hidden`.
- The container builds again when `SuluAdminBundle` is registered before this bundle in `config/bundles.php`: the `yiggle_form_wizard.model.*.class` parameters that the prepended `sulu_admin` configuration reads are now set while prepending, from the default or the configured `objects.<name>.model`.
- A confirmation no longer shows as sent when the worker died before sending it, and a retry after a failed customer mail no longer mails your organisation twice. Each mail is claimed before sending and marked sent after; a claim left unsent for 15 minutes counts as *Unconfirmed* on the Processing dashboard and is sent by the next retry. The organisation mail now appears on its own in the submission timeline. New migration `Version20261204120000`; see [UPGRADE.md](UPGRADE.md).
- Spam and guessing limits now hold when requests arrive at the same moment: the limits on discount code guesses, finished forms, customer mails and previews count under a lock, so parallel requests can no longer all pass on the same count. A guessed code takes its attempt before it is looked up and gets it back when it works. The bundle now requires `symfony/lock`; Symfony enables `framework.lock` on its own. With more than one web server, configure a shared lock store; see *Before you go live* in `docs/user/operating.md`.
- Exporting a form with many submissions no longer runs out of memory or time: CSV and Excel exports read submissions 200 at a time, release each batch once it is written and look up the payment status once per batch instead of once per row. 5,000 paid submissions export with about two queries per batch and under 32 MB. The output is unchanged.
- Pages with a form no longer stay in Symfony HttpCache or Varnish after the form is saved, taken offline, trashed or restored: the bundle clears them through Sulu's cache manager. A visitor's first view of a form no longer starts a session, so with Symfony's stateless `submit` CSRF token it can be shared-cached; the shared lifetime ends when the form closes. Everything after the first view stays private. See *HTTP cache and Varnish* in `docs/user/operating.md` (ADR 018).
- Visual form builder, field palette: *Add field* now shows the field types in their groups (*Basic*, *Choices*, *Prices*, *Text & media*, *Advanced*) with their own icons, instead of listing all of them under *Advanced*.
- Installation guide: installing without Flex now points to the recipe files on GitHub, because the Composer package does not contain `docs/`, and says how to register the bundle.
- Forms with a *Quantity × price* field, or a number field with both a minimum and a maximum, no longer fail with a server error on the website. They now show one message, *Enter a value from … to …*, when a value is out of range. This was broken since 0.5.0.
- A form that the server rejects on save now shows the reason in the admin toolbar instead of a generic server error: the 422 response of the form admin API also carries the message as `detail`.
- The *Steps & fields* tab no longer scrolls sideways: long step titles, field labels, URLs and option values wrap or are cut off with the full text on hover, and the builder switches to one column based on its own width, so also when the Sulu navigation is open.
- Payment settings and payment mails are read and saved in a Sulu host: their admin sections were never tagged there, as the interface sat in a directory the container does not scan.
- A new form starts as *Draft* instead of *Online*, so the overview no longer says *Online* while asking for a first question. A form can only be set *Online* once it has a question; otherwise *Status* shows *The form can only go online once it has a question.* Existing forms do not change; API clients that create forms see [UPGRADE.md](UPGRADE.md).
- The *Status* column in *Forms* shows *Draft* or *Online* again, and *Places* shows "12 of 50 places taken" instead of the bare maximum: the extra forms list columns were never tagged in a Sulu host, for the same reason.
- *Preview* shows a form in the form's own language (banner, buttons, step navigation and validation messages) instead of the browser or admin language.
- *Preview* shows the form inside a page of your website, with its layout, stylesheet and scripts, instead of as bare HTML. It uses the default page template of the webspace of the form's language; the new option `yiggle_form_wizard.preview.template` sets another template, which `yiggle:hive:check` reports when it does not exist.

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
