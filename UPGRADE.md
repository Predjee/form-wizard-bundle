# Upgrading

## 0.6 to 0.7

### Steps

1. **Update the bundle.** `composer require yiggle/hive-bundle:^0.7`. It brings `symfony/rate-limiter`, which the
   spam limits use now.
2. **Migrate the database.** Back up the database and run `bin/console doctrine:migrations:migrate`. The migration
   moves the answers to *Who buys?* and *Where are your customers?* that most forms gave into the shop settings, keeps
   them on a form that differs, and writes what a form sold onto its price fields (the `supplyKind` key of their
   config). It adds `charged_back_cents` and `charged_back_at` to `hive_submission_payment` and `charged_back_at` to
   `hive_orders`.
3. **Messenger routing (with invoices).** Route
   `Yiggle\Hive\Ordering\Application\Invoice\Message\IssueMissedInvoices` to `async`, like the other bundle
   messages; otherwise a missed invoice is issued during the request that completes the business details.
   `bin/console yiggle:hive:check` reports the bundle migrations and messages that are still missing.
4. **Scheduled commands.** With `symfony/scheduler`, the bundle's schedule purges unfinished uploads every hour:
   remove the `yiggle:hive:purge-uploads` cron line. Do not route the schedule's messages to another transport.
5. **Template overrides.** An override of `pricing/order_summary/_order_summary.html.twig` or of the receipt part of the
   confirmation mail: `order_summary_subtotal` and `order_summary_tax_lines` only render for a business now
   (`receipt.buyer.business`); a consumer sees the total and the new `order_summary_tax_included` block under it. Check
   `receipt.buyer` in an override that shows the subtotal or the VAT lines. A row of `receipt.vatBreakdown` is an object
   now: `vat.vat` becomes `row.taxMinor`, `vat.net` `row.netMinor`, `vat.gross` `row.grossMinor`; name it with
   `hive_tax_label(row, locale)` instead of reading `vat.rate`; `hive_tax_included(row, currency, locale)` gives the
   line under a consumer's total for a row of `receipt.taxIncludedRows`. Use `receipt.taxIncludedRows` and
   `receipt.notesReverseCharge` instead of filtering the rows in Twig. The mail macro
   `notification/mail/_vat_label.html.twig` is gone.
6. **Webhook receivers.** A `receipt.vat` row no longer carries `category`; rows taxed alike are one row. A seller who
   charges no tax sends no tax rows. `paymentStatus` can be `charged_back`.
7. **PHP code against the money contexts** (experimental in 0.6, stable from 0.7):

   - `PaymentSettings`: `getSupplyKind()` and `withSupplyKind()` are gone; set `SupplyKind::CONFIG_KEY` on a price
     field's config, or give a `SourceOption` or `SourceLine` its `supplyKind`. `getBuyers()` and `getSalesRegion()`
     return null while the form follows the shop settings; `withBuyers()` and `withSalesRegion()` become
     `withOwnCustomers(Buyers, SalesRegion)` and `withShopCustomers()`. `hasOwnCustomers()` now says whether the form
     differs from the shop.
   - `FormPaymentSettingsRepositoryInterface` only reads a form's settings: `settingsFor()` stays. `save()`,
     `anySendsInvoices()`, `anySellsAcrossBorders()`, `anySellsWhereRegisteredOutsideEu()` and `discountCodeCurrency()`
     are gone; change payment settings in the admin, and read them per form with `settingsFor()`.
   - The money interfaces only let you read; the bundle makes every change to a payment, order or refund itself, with
     the duplicate-webhook claim, the order, the place and code holds and the mails that go with it. React to the
     events instead (`PaymentInitiatedEvent`, `PaymentFailedEvent`, `PaymentChargedBackEvent`, `OrderPaidEvent`,
     `OrderRefundedEvent`, `ExtraPaymentReceivedEvent`). Gone:
     - `SubmissionPaymentInterface::transitionTo()`, `markStarted()`, `recordCheckout()` and `getReturnUrl()`.
     - `SubmissionPaymentRepositoryInterface::add()`, `claimTransition()` and `countOpen()`; the *Processing* overview
       shows the open payments.
     - `OrderInterface::followPayment()` and `followRefunds()`, `OrderLineInterface::shareDiscount()`,
       `RefundInterface::follow()` and `releasesPlaces()`, and `OrderRepositoryInterface::add()`.
   - An order line source or option source whose lines have no `supplyKind` sold what the form sold; they now sell
     admission. Give such lines their kind.
   - `SubmissionPaymentInterface::getAmount()` returns `Money` instead of a decimal string; use `getAmountMinor()` for
     the number in minor units.
   - `PaymentProviderInterface::startPayment()` returns `?ProviderCheckout` instead of the checkout URL: return
     `new ProviderCheckout($providerId, $checkoutUrl)` and drop the call to `$payment->recordCheckout()`; the bundle
     stores the id.
   - `PaymentProviderInterface::fetchStatus(string): PaymentStatus` becomes `fetchPayment(string): ProviderPayment`.
     Return `new ProviderPayment($status, $refundedMinor, $chargedBackMinor)`: the amounts are totals in minor units,
     0 when your provider does not report them. Keep a partially refunded payment `Completed`.
   - `TaxRegimeInterface::taxesPerRegion(): bool` is new: return `true` only when the seller's state or province changes
     their tax, so the shop settings ask for it.
   - `PaymentStatus` and `OrderState` have a new case `ChargedBack` (`charged_back`); a `match` over them needs an arm
     for it.
   - `FieldRole` (forms) has the new cases `BillingStreet`, `BillingCity` and `BuyerReference`; a `match` over it
     needs arms for them.
   - `OrderRefundedEvent::$refund` is always set and required when you create the event.
   - `RefundInterface::getLines()` can hold lines with `quantity` 0: a refund of an amount made at the provider sends
     money back but no units.

8. **Sulu admin.** The admin screens changed (*Mark as paid…*, *Send back…*, the inbox views, the builder palette).
   Refresh the copied admin package and rebuild:

   ```bash
   cd assets/admin && rm -rf node_modules/@yiggle && npm install && cd ../..
   bin/adminconsole sulu:admin:update-build
   ```

   Answer `n` when it asks to overwrite `webpack.config.js` and `package.json`; otherwise it drops the
   `@yiggle/hive-bundle` dependency and the build fails with `Can't resolve '@yiggle/hive-bundle'`.

9. **Caches and workers.** Run `bin/console cache:clear` and restart the Messenger workers.

10. **Shop settings and forms for e-invoices (with invoices).** Invoices issued from 0.7 on keep what 0.8 needs to send
    them as e-invoices over Peppol. Complete what applies to you:
    - Shop settings: street and number, postal code and city; for a Dutch seller the chamber of commerce number, for a
      Belgian seller the enterprise number. Fill in *Peppol ID for e-invoices* only if your accountant gave you one
      that differs from these.
    - Forms that sell to businesses: set *Used for* on the text fields that ask street and number, postal code, city
      and, if you ask one, the customer's own reference for the invoice.

    Invoices issued before 0.7 keep what they stored; they lack the buyer's address and cannot become e-invoices.

### Behaviour that changes without a step

- **Priced forms pay online by default when the site has one payment provider.** This applies only to a form whose
  payment settings were never saved; every form saved in 0.6 keeps the mode it stored, also when that was the offline
  default. With no provider or several, the default stays offline.
- **Consumers see prices including VAT** in the order summary, the mails and the retry page; a business still sees the
  subtotal and the VAT per rate. Amounts and invoices do not change.
- **A seller who charges no tax** shows no tax rows and is asked no tax questions; turning tax on again restores the
  stored rates.
- **Admin screens ask only what applies.** Without money, the builder does not offer price field types (fields
  already on a form stay); the inbox, mail settings and shop settings hide money and tax options that cannot apply.
  Stored answers are kept.
- **Rate limits slide** over `spam_protection.interval` instead of resetting on the hour, and every discount code
  checked counts once against `max_discount_attempts`, a valid one too. The options keep their names and defaults.

## 0.6 to 0.7: recovery

The migration has no way back: restore the database backup, run `composer require yiggle/hive-bundle:^0.6`, put back
the `yiggle:hive:purge-uploads` cron line if you removed it, rebuild the admin as in step 8 and restart the workers.
Payments, refunds and chargebacks that came in after the upgrade are in the provider's dashboard but not in the
restored database; record them by hand.

## 0.5 to 0.6

0.6 renames the package to Yiggle Hive, turns payments off unless you switch them on, and gives editors a new admin
(a visual form builder, an inbox and settings pages). No old name keeps working: there are no aliases, so a name you
miss fails with Symfony's own error (unknown class, configuration key, command, route or Twig function). Plan an hour
for a site without own code against the bundle.

| You … | Read |
|-------|------|
| run a site with forms | [Steps](#05-to-06-steps) |
| take payments | also step 4 and [Money](#05-to-06-money-experimental) |
| override templates or style the form | also [Templates and styles](#05-to-06-templates-and-styles) |
| receive webhooks, read exports or call the admin API | also [Integrations](#05-to-06-integrations) |
| have PHP code against the bundle | also [PHP code](#05-to-06-php-code) |

Every old name with its new one is in [Renamed names](#05-to-06-renamed-names).

## 0.5 to 0.6: steps

1. **Back up the database.** The migration has no `down()` step; restoring the backup is the way back (see
   [recovery](#05-to-06-recovery)).
2. **Wait until no payment is open, then drain Messenger.** The payment webhook moves to a new URL, so a payment
   started before the upgrade is not confirmed afterwards. Stop the workers and let the async transports run empty
   (`bin/console messenger:stats` shows 0): 0.6 cannot read a message queued under a class name from 0.5.
3. **Composer and bundle.** In `composer.json`, replace `"yiggle/form-wizard-bundle"` by
   `"yiggle/hive-bundle": "^0.6"` and run `composer update yiggle/hive-bundle`. In `config/bundles.php`, register
   `Yiggle\Hive\YiggleHiveBundle::class => ['all' => true]` instead of the old class.
4. **Configuration.**
   - Rename the key `yiggle_form_wizard:` to `yiggle_hive:` (and the file `config/packages/yiggle_form_wizard.yaml`),
     and service ids, parameters and tags from `yiggle_form_wizard.` to `yiggle_hive.`.
   - **Payments are off by default.** A site whose forms take payments sets `yiggle_hive.commerce.enabled: true`;
     otherwise its forms become free. `yiggle:hive:check` reports forms that took payments while it is off.
   - Move `payment` or `notifiers.payment` (deprecated in 0.5) under `commerce.payment`.
   - The sender and Mollie settings read `YIGGLE_HIVE_DEFAULT_FROM_EMAIL`, `YIGGLE_HIVE_DEFAULT_FROM_NAME`,
     `YIGGLE_HIVE_MOLLIE_API_KEY` and `YIGGLE_HIVE_MOLLIE_WEBHOOK_URL_BASE` by default. Rename the
     `YIGGLE_FORM_WIZARD_*` variables in `.env.local`; a configuration file that only read them can go.
   - **Uploads.** Without `uploads.directory`, files are now kept in `var/hive_uploads` instead of
     `var/form_wizard_uploads`. Move the directory, or set
     `yiggle_hive.uploads.directory: '%kernel.project_dir%/var/form_wizard_uploads'`; until then the admin cannot
     open files uploaded before.
   - The bundle now uses Symfony's lock for its spam and guessing limits. With more than one web server, configure a
     shared lock store (`framework.lock`); see *Before you go live* in [Operating](docs/user/operating.md).
   - If `config/packages/doctrine_migrations.yaml` maps `Yiggle\FormWizardBundle\Migrations` to
     `vendor/yiggle/form-wizard-bundle/migrations`, remove that line. The bundle registers its migrations itself.
5. **Code, templates and translations.**
   - Run the Rector set the bundle ships and review the diff:
     `->withSets([__DIR__ . '/vendor/yiggle/hive-bundle/rector/hive-rename.php'])`. It renames every PHP class.
     Rector does not see strings: rename message classes in `framework.messenger.routing` and a Sulu page
     template's `<controller>` yourself.
   - Move template overrides from `templates/bundles/YiggleFormWizardBundle/` to `templates/bundles/YiggleHiveBundle/`,
     to their [new paths](#05-to-06-renamed-names), and write `@YiggleHive/` instead of `@YiggleFormWizard/`.
   - Rename the Twig functions, form theme blocks, CSS classes and data attributes in your templates, styles and
     scripts, and link the stylesheet as `asset('yiggle/hive-bundle/hive.css')`.
   - Move translation overrides: `yiggle_form_wizard.<locale>.yaml` becomes `yiggle_hive.<locale>.yaml`, and keys
     under `yiggle_form_wizard:` (also in `admin.<locale>.yaml`) move under `yiggle_hive:`. Old overrides are
     ignored without a warning.
   - In your route imports, write `@YiggleHiveBundle` and the type `yiggle_hive`.
6. **Database.** Run `bin/console doctrine:migrations:migrate`. The release's one migration, `Version20261215120000`,
   keeps every row of 0.5 and:
   - renames every `fw_*` table to `hive_*`, and moves the role grants, per-form permissions, activities, trash
     items and page references that name the bundle;
   - gives roles the new [task permissions](#05-to-06-integrations) they had through forms and submissions;
   - gives every submission a readable reference (`K7M4-Q2XP`) and the questions it was answered against, rebuilt
     from its form;
   - rewrites the VAT rate of price fields to a tax category, the repeatable group's key to `repeatable_group`, the
     variable chips in mail texts and the payment mode (`none` becomes `offline`, a paid mode `online`);
   - logs the organisation mail of every confirmed submission, turns on *Follow up each submission* for forms with a
     handled submission and drops the unused `enabled` column of forms;
   - adds the empty tables of orders, invoices, refunds, reservations, discount code series, shop settings and tax
     rates.
7. **Sulu admin.** In `assets/admin/package.json`, replace the `@yiggle/form-wizard-bundle` dependency by
   `"@yiggle/hive-bundle": "file:../../vendor/yiggle/hive-bundle/assets/admin/"` and write
   `import '@yiggle/hive-bundle';` in `assets/admin/app.js`. Then refresh the copy and rebuild:

   ```bash
   cd assets/admin && rm -rf node_modules/@yiggle && npm install && cd ../..
   bin/adminconsole sulu:admin:update-build
   ```

   npm keeps a copied `file:` package that has no version, so remove it first; `npm install` alone leaves the old
   admin in place.
8. **Website controllers.** In `assets/controllers.json`, rename the key `@yiggle/form-wizard-bundle` to
   `@yiggle/hive-bundle`, then run `bin/console yiggle:hive:install` to add the new `step-focus` and `frame-exit` controllers.
9. **Cron and deploy scripts.** Call the console commands by their new names (`yiggle:hive:purge`,
   `yiggle:hive:purge-uploads`, …).
10. **Caches and workers.** Run `bin/console cache:clear`, restart the Messenger workers and run
    `bin/console yiggle:hive:check`. Clear the HTTP cache once (empty `var/cache/<env>/http_cache`, or purge your
    proxy), and run `bin/adminconsole cmsig:seal:reindex --index=admin` once so existing forms show up in Sulu's
    admin search.
11. **Outside the site.** Point webhook receivers at the [new headers and payload](#05-to-06-integrations), and move
    rate limits, firewall rules or a payment provider allowlist from `/_wizard/…` and `/wizard/webhook/…` to
    `/_hive/…`.
12. **Roles.** In *Settings > User roles*, narrow the new *Integrations*, *Payment*, *Shop settings* and *Export
    submissions* permissions where a role should not have them.

## 0.5 to 0.6: renamed names

**Package and PHP.**

| 0.5 | 0.6 |
|-----|-----|
| `yiggle/form-wizard-bundle`, `Yiggle\FormWizardBundle\YiggleFormWizardBundle` | `yiggle/hive-bundle`, `Yiggle\Hive\YiggleHiveBundle` |
| namespace `Yiggle\FormWizardBundle\` | `Yiggle\Hive\`; the Rector set renames every class |
| `Wizard*` types (`WizardFormInterface`, `WizardSubmissionInterface`, `#[AsWizardFieldType]`, `WizardSubmissionCompletedEvent`, …) | without `Wizard` (`FormInterface`, `SubmissionInterface`, `#[AsFieldType]`, `SubmissionCompletedEvent`, …) |
| `Commerce\…`, `Mail\…`, `Webhook\…` | `Pricing`, `Discount`, `Tax`, `Payment`, `Ordering`, `Notification` |
| `@YiggleFormWizard`, `templates/bundles/YiggleFormWizardBundle/` | `@YiggleHive`, `templates/bundles/YiggleHiveBundle/` |
| `@yiggle/form-wizard-bundle` (admin and Stimulus), `yiggle--form-wizard-bundle--*` | `@yiggle/hive-bundle`, `yiggle--hive-bundle--*` |
| `form_wizard.css` | `hive.css` |

**Configuration, commands and makers.**

| 0.5 | 0.6 |
|-----|-----|
| `yiggle_form_wizard:`, services, parameters and tags `yiggle_form_wizard.*` | `yiggle_hive:`, `yiggle_hive.*` |
| `objects` | gone, see [PHP code](#05-to-06-php-code) |
| `YIGGLE_FORM_WIZARD_*` | `YIGGLE_HIVE_*` |
| `yiggle:form-wizard:check`, `:validate`, `:purge`, `:purge-uploads`, `:personal-data`, `debug:form-wizard` | `yiggle:hive:check`, `:validate`, `:purge`, `:purge-uploads`, `:personal-data`, `debug:hive` |
| `make:wizard-field-type`, `make:wizard-payment-provider` | `make:hive-field-type`, `make:hive-payment-provider` |

**Website.**

| 0.5 | 0.6 |
|-----|-----|
| `/_wizard/{id}`, `fw_wizard` | `/_hive/form/{id}`, `hive_form` |
| `/_wizard/pay/{submission}`, `fw_wizard_pay` | `/_hive/pay/{submission}`, `hive_pay` |
| `POST /wizard/webhook/{provider}`, `fw_wizard_payment_webhook` | `POST /_hive/webhook/{provider}`, `hive_payment_webhook` |
| `POST /_wizard/preview/{id}`, `fw_wizard_preview` | `POST /_hive/receipt-preview/{id}`, `hive_receipt_preview` |
| `/_wizard/fake-payment/{reference}`, `fw_fake_payment` | `/_hive/fake-payment/{reference}`, `hive_fake_payment` |
| URL parameters `fw_submission`, `fw_wizard_id`, `fw_sig` | `hive_submission`, `hive_form_id`, `hive_sig` |
| `form_wizard()`, `form_wizard_shows_receipt()` | `hive_form()`, `hive_shows_receipt()` |
| `form_wizard_commerce_enabled()` | `hive_costs_money(form)` |
| `yw_captcha()`, `yw_class()`, `yw_form_attributes()`, `yw_heading()`, `yw_page_template()`, `yw_width_class()` | `hive_captcha()`, `hive_class()`, `hive_form_attributes()`, `hive_heading()`, `hive_page_template()`, `hive_width_class()` |
| `<twig:FormWizard id="…" />` | `<twig:HiveForm id="…" />` |
| theme blocks `wizard_flow`, `dynamic_wizard_step`, `wizard_navigator`, `wizard_content_block`, `wizard_file_upload`, `wizard_repeatable_group`, `wizard_repeatable_row` | `hive_flow`, `hive_step`, `hive_navigator`, `hive_content_block`, `hive_file_upload`, `hive_repeatable_group`, `hive_repeatable_row` |
| theme helpers `yw_width`, `yw_describedby`, `yw_condition_row_attributes` | `hive_width`, `hive_describedby`, `hive_condition_row_attributes` |
| posted names `wizard_flow[…]`, `_wizard_id`; step option `wizard_step` | `hive_flow[…]`, `_hive_form_id`; `step` |
| template variables `wizard`, `wizardId`, `wizard_views` | `hiveForm`, `formId`, `hive_form_views` |
| `yw-*` classes, `data-yw-*`, `--yw-*` tokens | `hive-*`, `data-hive-*`, `--hive-*` |
| element ids `wizard-frame-{id}`, `wizard-receipt-*` | `hive-frame-{id}`, `hive-receipt-*` |
| translation domain `yiggle_form_wizard`, keys `…submission.wizard.*` | `yiggle_hive`, `…submission.flow.*` |
| Sulu property types `single_wizard_selection`, `wizard_selection` | `single_hive_form_selection`, `hive_form_selection`; stored page content keeps its value |
| newsletter mail templates `mail/form_wizard/newsletter.*.twig` | `mail/hive/newsletter.*.twig` |

**Templates** (under `templates/bundles/YiggleHiveBundle/`).

| 0.5 | 0.6 |
|-----|-----|
| `submission/wizard/FormWizard.html.twig` | `submission/flow/HiveForm.html.twig` |
| `submission/wizard/…` (every partial, `captcha/`, `variants/`) | `submission/flow/…` |
| `submission/form/wizard_theme.html.twig` | `submission/form/form_theme.html.twig` |
| `submission/pages/wizard_page.html.twig` | `submission/pages/form_page.html.twig` |
| `commerce/wizard/_receipt.html.twig`, `_receipt_mobile.html.twig` | `pricing/flow/_receipt.html.twig`, `_receipt_mobile.html.twig` |
| `commerce/streams/receipt/update.stream.html.twig` | `pricing/streams/receipt/update.stream.html.twig` |
| `commerce/wizard/_payment_result.html.twig` | `payment/flow/_payment_result.html.twig` |
| `commerce/payment/fake.html.twig`, `retry.html.twig` | `payment/fake.html.twig`, `retry.html.twig` |
| `mail/emails/wizard_mail.html.twig`, `wizard_mail.txt.twig` | `notification/mail/form_mail.html.twig`, `form_mail.txt.twig` |

**Database, roles and admin.**

| 0.5 | 0.6 |
|-----|-----|
| tables, indexes and keys `fw_*` | `hive_*` (renamed by the migration) |
| security contexts `yiggle.dynamic_form_wizard`, `_submissions`, `_processing` | `yiggle.hive.forms`, `.submissions`, `.processing` |
| admin API `/admin/api/fw/…`, route names, resource, list and form keys `fw_*` | `/admin/api/hive/…`, `hive_*` |
| admin field types `fw_*` (`fw_condition`, `fw_mail_text`, …) | `hive_*` |
| admin addresses `#/form-wizard/forms`, `#/forms/{id}/webhook-log` | `#/hive/forms`; the webhook log is on each webhook's card |

Own queries, Doctrine mappings, role fixtures or admin code that name a `fw_*` table, an old context or an
`/admin/api/fw/` path need the new name. Released migrations keep the namespace `Yiggle\FormWizardBundle\Migrations`,
so `doctrine_migration_versions` needs no change.

## 0.5 to 0.6: integrations

**Webhooks.** Payloads say `"version": 2` and come with the user agent `yiggle-hive-webhook/2`; headers are
`X-Hive-Signature`, `X-Hive-Event`, `X-Hive-Delivery` and `X-Hive-Test`. In the payload:

- `submission.reference` is the readable reference (`K7M4-Q2XP`); the uuid is `submission.id`.
- Amounts end in `Minor` instead of `Cents` (`submission.totalMinor`, `receipt.lines[].amountMinor`,
  `subtotalMinor`, `totalMinor`, `vat[].netMinor`, `vat[].vatMinor`): minor units of the currency.
- Each `vat` row adds `category`, `jurisdiction`, `scheme` and `name`; `rate` stays (`"21"`, `"exempt"`).
- Without payments, `submission.currency`, `submission.totalMinor` and `receipt` are left out instead of `null`.
- New keys `submission.invoiceNumber` and `submission.creditNoteNumber`, and the events `submission.cancelled` and
  `submission.refunded`, each switched on per webhook.

**Export.** The column *Reference ID* (the uuid) is *Reference* (the readable reference). Amounts show for every form
with prices, the payment status column only for forms paid online, and tax columns say *Tax*. A renamed question
stays one column under its current label; a removed one keeps its column at the end. Cancelled registrations are
left out unless the filter asks for them.

**Admin API.**

- A form has `status` (`draft` or `online`) instead of `published` and `enabled`; `POST /admin/api/hive/forms`
  creates a draft unless it sends `status: online`, and a form without questions cannot go online (422).
- `GET` returns `revision`; a `PUT` with an older one answers `409`. A `PUT` without a settings key keeps its stored
  value (0.5 cleared texts that were not sent).
- A form `GET` leaves out what the user may not see (`_hidden`) and marks what they may not change (`_readOnly`).
- New task permissions guard what used to need the form or submission permission: `yiggle.hive.integrations`
  (webhooks, their secret and deliveries), `yiggle.hive.payment` (payment settings, discount codes, refunds),
  `yiggle.hive.shop_settings` and `yiggle.hive.submissions_export`. The migration grants them to every role that had
  the access, so nobody loses it.
- The submission detail returns `reference`, `status` and ordered `sections` instead of `overview`.

## 0.5 to 0.6: templates and styles

- **Cascade layers.** `hive.css` sits in the layers `yiggle.tokens`, `yiggle.base` and `yiggle.components`, so CSS
  outside a layer now always wins. Check buttons, inputs and choice cards; `!important` added only to beat the bundle
  can go. If your CSS uses layers, declare `@layer yiggle.tokens, yiggle.base, yiggle.components, site;` first.
- **Colours.** For contrast the main button's text is dark (`--hive-on-primary: #0f172a`) and `--hive-danger` is
  `#be123c`. Set the tokens to keep the old look.
- **Order summary.** The success page shows the cost overview from `pricing/order_summary/_order_summary.html.twig`;
  an override of `_summary_details.html.twig` or `_receipt.html.twig` no longer changes it. Overrides of
  `_sidebar.html.twig`, `_receipt_mobile.html.twig` or the receipt stream pass `hiveForm` on to `_receipt.html.twig`,
  and a copy of `_sidebar.html.twig` adds the `#hive-receipt-announcer` live region.
- **Summary on the thank-you step.** With *Show a summary on the final step* on, the success page also shows the
  visitor's answers from `submission/flow/_answers.html.twig`. A copy of `_success.html.twig` includes it with the
  new `answers` variable.
- **Own form variants.** `hive_form_attributes(formId, attr = {}, receipt = false)` wires the live receipt only when
  asked: pass `hive_shows_receipt(hiveForm)` as `receipt`, as the bundle's `card` and `inline` variants do.
- **Error summary.** A failed step shows `_error_summary.html.twig` above its fields, with the theme hooks
  `error_summary`, `error_summary_title`, `error_summary_list` and `error_summary_item`.
- **Optional.** Set `"fetch": "lazy"` for the bundle's controllers in `assets/controllers.json`, so pages without a
  form load none of its JavaScript.

## 0.5 to 0.6: PHP code

**Entities are final.** The bundle's entities are `final` and `@internal`; a host no longer replaces the form or
submission model. The `objects` option, `BaseForm`, `BaseSubmission`, the factories and extending the repositories are
gone, and `resolve_target_entities` no longer maps `FormInterface` or `SubmissionInterface`. Keep own data in an entity
of your own that stores the form or submission uuid ([Own data](docs/developer/extending/own-data.md)):

1. Create the entity with a unique `formUuid` column and your columns.
2. In a migration, copy the data: `INSERT INTO app_form_cost_center (form_uuid, cost_center) SELECT uuid, cost_center
   FROM hive_forms`, then drop the columns from the bundle table.
3. Read and write it in a settings section by `$form->getUuid()`.

The bundle needs `doctrine/orm` 3.4 and, on DoctrineBundle 2, version 2.19.

**Reading, not writing.** `FormInterface` and `SubmissionInterface` lost their setters; the admin, the settings
sections and the bundle's flow change them. `FormInterface::isEnabled()` is gone: read `isPublished()`. Steps, fields
and the mail, availability and completion settings are `@internal`. `FormInterface`, `SubmissionInterface`, their
repositories, `FormProviderInterface`, `ConditionEvaluatorInterface` and `SubmissionMailerInterface` are for calling,
not implementing: a minor release may add methods. `SubmissionRepositoryInterface::remove()` no longer flushes.

**Field types.** A field type is built from parts ([Field types](docs/developer/extending/field-types.md)). Every own
field type adds `implements Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface`; one without it
stops the container build with its name. Override `getValueKind()` when conditions should offer a number, a date or
its options.

| 0.5 | 0.6 |
|-----|-----|
| `implements DisplayOnlyFieldTypeInterface` | `takesAnswers()` returning `false` |
| `implements FieldTypePresentationInterface` | drop it; `getAdminIcon()` and `getAdminCategory()` are on every handler |
| `AdminComplexityAwareInterface` | part of `FieldTypeDefinitionInterface` |
| `PriceAwareFieldTypeHandlerInterface`, `ItemizedPriceFieldTypeHandlerInterface` | `Pricing\Domain\FieldType\FieldPriceInterface::priceItems()` |
| `ReceiptAwareFieldTypeHandlerInterface::getReceiptDescription()` | `FieldPriceInterface::receiptDescription()` |
| `ReceiptTriggeringFieldTypeHandlerInterface::shouldTriggerReceiptUpdate()` | `FieldPriceInterface::triggersReceiptUpdate()` |
| `FieldRole::forType()`, `fitsType()` | the field type's `getFieldRoles()` |
| a field type key the bundle compared | `AnswerDisplayInterface`, `EmailAnswerInterface`, `FileAnswerInterface`, `OptionSourceFieldTypeInterface`, `RowContainerFieldTypeInterface` |

A setting only a price needs is marked `AdminFieldTypeInterface::PART => CoreFieldType::PRICE_PART` in
`getSuluProperties()`.

**Settings tabs and admin lists in PHP.** The *Details* tab is *Settings*, and the *Settings*, *Emails* and *Payment*
tabs are drawn by the bundle from `FormSettingsSectionInterface` services (form keys `hive_form_settings`,
`hive_form_emails`, `hive_form_payment`). `config/forms/fw_form_*.xml`, `WizardFormAdminSectionInterface` and host XML
for these tabs are gone; a section keeps `read()` and `write()` and adds `build()`:

```php
final readonly class CostCenterSection implements FormSettingsSectionInterface
{
    public static function key(): string { return 'app.cost_center'; }
    public static function payloadKeys(): array { return ['costCenter']; }
    public function tab(): string { return FormSettingsTab::SETTINGS; }
    public function position(): int { return 950; }
    public function isAvailable(): bool { return true; }
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('app.accounting');
        $section->text('costCenter', 'app.cost_center')->colspan(6);
    }
    public function read(FormInterface $form): array { /* as before */ }
    public function write(FormInterface $form, array $payload): void { /* as before */ }
}
```

Admin lists and forms (`hive_forms_list`, `hive_submissions_list`, `hive_form_add`, …) are `AdminListInterface` and
`AdminFormInterface` services; `config/lists/` and `config/forms/` are gone. Add a column by decorating the list:

```php
#[AsDecorator('Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormsList')]
final readonly class CostCenterFormsList implements AdminListInterface
{
    public function __construct(#[AutowireDecorated] private AdminListInterface $inner) {}
    public static function key(): string { return 'hive_forms_list'; }
    public function build(AdminListBuilder $list): void
    {
        $this->inner->build($list);
        $list->column('costCenter', 'app.cost_center')->visible()->entityField('costCenter');
    }
}
```

**Admin screens.** The *Steps* tab is the visual form builder and the *Submissions* tab an inbox; Sulu's block editor
and the submissions table are gone, and with them the toolbar actions `yiggle_form_wizard.export`,
`.open_submission` and `.resend_confirmation` and the view `yiggle_form_wizard.root`. A host tab gets a `tabOrder`
(*Steps & fields* 1024, *Settings* 2048, *Emails* 3072, *Payment* 3584, *Submissions* 5120).

**Other changes.**

- Each extension point has its interface, attribute and base class in one namespace: `AsFieldType` and
  `AbstractFieldTypeHandler` in `Form\Domain\FieldType`, `AsPaymentProvider` in `Payment\Application`.
- Removing a step field from its step only detaches it; code that deletes step fields removes them from the entity
  manager.
- The queue sends the two confirmation mails one by one; decorating `SubmissionMailerInterface::sendSubmissionMails()`
  no longer changes them. Reports on `hive_sent_notifications` count rows with a `sent_at`.
- `InvalidFormDefinition` takes an optional `property`, `stepId`, `fieldId` and `row`, returned in the 422 response.

## 0.5 to 0.6: money (experimental)

Prices, payments, discount codes, VAT and orders are experimental until 0.7: their `@api` types are also
`@experimental` and may change in any release.

- **Payment modes.** `PaymentMode` has `Offline` and `Online`; `None`, `Required` and `Afterward` are gone and the
  admin API takes `paymentMode: offline|online`. Whether a form costs money follows from its prices: code that
  compared `PaymentMode::None` checks the prices, code that compared `Required` compares `Online`.
- **Tax categories.** A price field stores `taxCategory` (`standard`, `reduced`, `reduced_2`, `zero`, `exempt`) and
  `pricesExcludeTax` instead of `vatRate` and `pricesExcludeVat`; code or imports that write field configuration use
  the new keys. Templates that used `vat.rate.value` use `vat.rate.percentage` and `vat.rate.exempt`, and the
  receipt keys `vat_rate`, `vat_exempt` and `vat_rate_country` are `tax_rate`, `tax_exempt` and `tax_rate_country`.
- **Amounts in minor units.** Every `@api` name, payload key and template variable that ended in `Cents` ends in
  `Minor`. `FieldPriceInterface::priceItems()` and `receiptDescription()` take the form's `Currency` as their last
  argument; templates format amounts with `amount|hive_money(currency, locale)`.
- **Payment providers.** Type the attempt as `SubmissionPaymentInterface` and store the provider's reference with
  `$payment->recordCheckout($reference, $checkoutUrl)`; `setProviderReference()` and `setReturnUrl()` are gone. A
  provider that can refund implements `RefundingPaymentProviderInterface`.
- **Events.** `WizardPaymentInitiatedEvent` and `WizardPaymentFailedEvent` are `Payment\Domain\Event\PaymentInitiatedEvent`
  and `PaymentFailedEvent`.
- **Own webhook keys and export columns.** `WebhookSubmissionFieldsInterface` is
  `WebhookPayloadContributorInterface` (`submissionFields()`, `sections()`).

## 0.5 to 0.6: recovery

Restore the database backup, run `composer remove yiggle/hive-bundle` and `composer require
yiggle/form-wizard-bundle:^0.5`, put the old bundle class back in `config/bundles.php`, restore the admin package and
rebuild the admin.

## 0.4 to 0.5: steps

Work through the list in order. The [reference](#04-to-05-reference) below maps every v0.4.2 name to its 0.5.0
successor; the [behaviour changes](#04-to-05-behaviour-changes) and the [PHP API changes](#04-to-05-php-api)
describe what works differently.

1. **Back up the database.** The upgrade migration cannot be rolled back; restoring the backup is the way back.
2. **Drain Messenger.** Stop the workers and let the async transports run empty (`bin/console messenger:stats`
   shows 0), including `failed`. Messages queued by 0.4.2 under `Message\ProcessSubmission` are still delivered
   until 0.6, but an empty queue avoids replaying old payloads against new handlers.
3. **Composer.** Run `composer require yiggle/form-wizard-bundle:^0.5`. The bundle now also requires
   `doctrine/migrations`, `symfony/messenger`, `symfony/clock`, `symfony/http-client`, `symfony/html-sanitizer`,
   `twig/intl-extra` and `league/flysystem`, plus the PHP extensions `intl`, `mbstring`, `iconv`, `ctype` and
   `filter`. Optional: `symfony/scheduler` (nightly retention purge), `symfony/ux-twig-component`
   (`<twig:FormWizard>`), `ext-zip` (Excel export). Run `composer dump-autoload`: an optimized classmap still points
   to the old paths. Doctrine ORM 2 is no longer supported: the bundle needs ORM 3 with DBAL 4.5 or newer.
4. **Configuration.** Move `yiggle_form_wizard.payment` under `commerce` (the old key still works until 0.6, with a
   deprecation):

   ```yaml
   yiggle_form_wizard:
       commerce:
           payment:
               mollie: { api_key: '%env(MOLLIE_API_KEY)%' }
   ```

   `commerce.payment.mollie.enabled` now defaults to "on when an API key is set"; `enabled: true` without a key is
   a configuration error. All other options are new and have defaults; `bin/console config:dump-reference
   yiggle_form_wizard` shows them.
5. **Routes.** Replace the two route imports that pointed into `src/` with the bundle's route loader:

   ```yaml
   # config/routes/yiggle_form_wizard.yaml
   fw_admin_api:
       resource: admin
       type: yiggle_form_wizard
   fw_website_api:
       resource: website
       type: yiggle_form_wizard
   ```

6. **Messenger routing.** Route `Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission`,
   `Mail\Application\Message\SendStatusMail` and `Webhook\Application\Message\SendWebhook` to an async transport.
   Do not route `Submission\Application\Message\CompleteWizard`, also not through `'*'`: it must run synchronously.
   See the [Messenger](#messenger) table.
7. **Database.** The bundle registers its migrations itself; remove a `Yiggle\FormWizardBundle\Migrations` entry
   from `doctrine_migrations.migrations_paths` if you added one. Run `bin/console doctrine:migrations:migrate`. Two bundle migrations run: `Version20260401000000` (the v0.4.2
   baseline) skips itself because `fw_forms` exists; `Version20261125120000` renames the columns to explicit
   snake_case names, adds the new columns and tables, moves the payment data into `fw_form_payment_settings` and
   `fw_submission_payment` and drops the old payment columns. Existing forms stay published. Do not run
   `doctrine:migrations:diff` for the `fw_*` tables, before or after. A host migration that touches `fw_*` tables
   runs before the bundle ones (`DoctrineMigrations\` sorts before `Yiggle\`), so on a fresh database it must skip
   when `fw_forms` does not exist yet. Afterwards `bin/console doctrine:schema:validate` reports the mapping and
   database in sync.
8. **Sulu page templates.** Point `<controller>` in page templates that render a wizard to
   `Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Website\WizardContentController::indexAction`.
9. **Permissions.** Two security contexts are new: grant `VIEW` on `yiggle.dynamic_form_wizard_submissions` to roles
   that may see submissions and exports (`EDIT` to resend confirmations, `DELETE` to delete), and `VIEW` on
   `yiggle.dynamic_form_wizard_processing` to technical roles that watch the queue.
10. **PHP code.** Update `use` statements, service ids and type hints with the [Classes](#classes) table and apply
    the [PHP API changes](#04-to-05-php-api).
11. **Template overrides.** Overrides in `templates/bundles/YiggleFormWizardBundle/` moved per context
    ([Templates](#templates)) and the markup changed: copy the new template and apply your changes again.
12. **Translation overrides.** Rename overridden keys with the [Translation keys](#translation-keys) tables, website
    and admin.
13. **Stimulus.** In `assets/controllers.json`, replace the bundle's entry: v0.4.2 listed `form-validation` and
    `receipt-trigger`, both disabled; 0.5.0 enables `condition`, `field-validation`, `receipt-trigger`, `repeatable`
    and `captcha`. Drop any `app.register()` calls or `form-validation` → `field-validation` patches you added for
    the bundle.
14. **Sulu admin.** Refresh a copied `file:` admin package first, then run `bin/adminconsole sulu:admin:update-build`.
15. **References.** Run `bin/adminconsole sulu:reference:refresh` once, so pages saved before the upgrade show up on
    a form's *Insights → References* tab and in the delete warning.
16. **Cache and workers.** Run `bin/console cache:clear` and restart the Messenger workers.

## 0.4 to 0.5: behaviour changes

**Spam protection** is on by default: a honeypot field, at least 3 seconds between opening and finishing a wizard,
and at most 20 finished wizards per IP address per interval (`spam_protection.*`). A captcha is optional per form.

**Removing a form** in the Sulu admin moves it to Sulu's trash instead of deleting it. Its submissions, files,
payments and mails stay until the trash item is removed, which deletes them as before; retention keeps running for
trashed forms. Trashed forms are hidden from the admin, the website and content selection. Sulu hosts need
`SuluTrashBundle` and `SuluActivityBundle` registered, as in the Sulu skeleton.

**Forms in use.** A form's *Insights* tab lists its activity and the pages, snippets and articles that embed it.
Removing a form that is still embedded first shows Sulu's "referenced by" dialog; the editor can still remove it.

**Payments**

- A submission has its own status (`submitted`, `awaiting_payment`, `completed`, `cancelled`); each payment attempt
  is a separate record with its own `PaymentStatus`, which gained `refunded`. Status filters in the admin list,
  export and `WizardFormProviderInterface` take submission statuses. In Twig, `submission.status.value` is the
  submission status; the `paymentStatus` mail variable is the latest attempt's status.
- The submission is marked as awaiting payment, and holds its place, before the provider is called. A failed
  attempt keeps it awaiting payment until the reservation window of its latest attempt ends
  (`capacity.reservation_minutes`).
- Payment return links expire 24 hours after signing and carry the submission instead of a status. Return links
  issued by 0.4.2 are ignored; provider webhooks still update those submissions.
- The provider webhook answers an empty HTTP 200 for known and unknown transaction references; a provider mismatch
  answers 404, a processing error 500.
- Starting a Mollie payment on `localhost` without `commerce.payment.mollie.webhook_url_base` throws a
  `LogicException`. Use the `fake` provider locally (on in debug mode).
- The currency comes from the form (default EUR); the `/_wizard/{id}` route no longer has a `currency` default.

**Forms and content**

- The new **Published** setting gates public forms, submissions and receipt previews. Existing forms are migrated as
  published.
- Rich text from the admin is sanitized when rendered: scripts, embedded content and event handlers no longer
  render. In your own templates use `|sanitize_html('yiggle_form_wizard.admin_html')` instead of `|raw`.
- Visibility rules, once configured, apply on the server too: hidden fields do not validate, add no price and are
  removed at completion. Forms without rules behave as before.

**Markup and mails**

- Templates render `yw-*` hook classes plus the classes from `theme.classes`. If you copied templates only to change
  classes, delete the overrides and configure the classes instead.
- The step title is an `h2`; set `theme.heading_level: 1` for the old `h1`.
- Every field renders an empty `.yw-errors` container; hide it when empty (`.yw-errors:empty { display: none }`).
- Mails get a plain-text part; mail colours come from `mail.theme`.
- Yes/no answers in exports and mails are `TranslatableMessage`s instead of `__trans__:export.yes` strings.
- Mails, receipts, the test mail and webhook labels use the form's new *Language* setting instead of the locale of
  the request or worker. Upgraded forms have none, so they use `kernel.default_locale`; set it on forms in another
  language. The upgrade migration adds the nullable `fw_forms.locale` column; nothing else to do.

**Retention.** Forms without their own retention period use `retention.months`, which defaults to `null`: nothing is
purged until you configure it or pass `--older-than`.

## 0.4 to 0.5: PHP API

Only code that implements or calls the bundle's classes needs these changes. Classes tagged `@internal` may change
in any release; `docs/developer/extending/` lists the `@api` surface.

**Trash.** `WizardFormInterface` gained `moveToTrash()`, `restoreFromTrash()`, `isTrashed()` and `getTrashedAt()`
(implemented by `BaseWizardForm`). `WizardFormRepositoryInterface::findByUuid()`, `findByUuids()`,
`findWithStructure()` and `findAll()` skip trashed forms; use `findTrashedByUuid()` or `findAllIncludingTrashed()` to
reach them.

**Repositories.** Custom implementations of the repository interfaces must add the new methods:

| Interface | New in 0.5.0 |
| --- | --- |
| `Form\Domain\Repository\WizardFormRepositoryInterface` | `add()` and `remove()` (register only; the caller flushes), `findByUuids()`, `findAll()`, `findTrashedByUuid()`, `findAllIncludingTrashed()`, `isStepIdInUse()` |
| `Submission\Domain\Repository\WizardSubmissionRepositoryInterface` | `remove()`; `findOneByPaymentReference()` is gone (see Submissions) |

**Admin writes.** The form admin no longer calls the form updater service directly: creating, changing and
removing a form are `Create/Modify/RemoveWizardFormMessage`s on `sulu_message_bus`, flushed by Sulu's middleware
([ADR 003](docs/adr/003-admin-writes-via-sulu-message-bus.md)). The messages, their handlers and the updater are
`@internal`. A host that decorated the v0.4.2 updater or admin controller to store its own form data implements
`WizardFormAdminSectionInterface` instead ([Own data](docs/developer/extending/own-data.md)); other code changes forms
through the repositories and models.

**Form settings.** Settings that had their own getter and setter on `WizardFormInterface` moved into immutable value
objects. Read through the object, change by passing a new one built with its `with…()` methods:

```php
// v0.4.2
$form->getSubject();
// 0.5.0
$form->getMailSettings()->getSubject();
$form->setAvailabilitySettings($form->getAvailabilitySettings()->withMaxRegistrations(50));
```

| Object | Settings |
| --- | --- |
| `getMailSettings()` | subject, sender, mail texts, receivers, customer e-mail field, admin/customer mail switches, form copy |
| `getCompletionMessages()` | submit label, success title, text and link |
| `getAvailabilitySettings()` | maximum registrations, open until, closed message (new) |

Twig follows the same path: `wizard.successTitle` becomes `wizard.completionMessages.successTitle`,
`wizard.fromName` becomes `wizard.mailSettings.fromName`.

**Payment settings** (`paymentMode`, `paymentProvider`, `fixedAmount`, `showReceipt`, currency) left the form. Read
them through `Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface::settingsFor($form)`. The wizard
templates receive a `showReceipt` variable instead of `wizard.showReceipt`; overrides that show prices check
`form_wizard_commerce_enabled()`.

**Submissions.**

| v0.4.2 | 0.5.0 |
| --- | --- |
| `getStatus(): PaymentStatus`, `setStatus()` | `getStatus(): SubmissionStatus`, `getCompletedAt()` |
| `getPaymentReference()`, `getProvider()` | `Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface::latestOf($submission)?->getProviderReference()`, `->getProvider()` |
| `getReturnUrlSigned()` | `getReturnUrl()` (the page the form was submitted from) |
| `getForm()->getSubmissions()`, `addSubmission()`, `removeSubmission()` | removed; query `WizardSubmissionRepositoryInterface` |
| `WizardSubmissionRepositoryInterface::findOneByPaymentReference()` | `SubmissionPaymentRepositoryInterface::findByProviderReference()` |

**Custom entities.** Extend `BaseWizardForm` and `BaseWizardSubmission` and register them under
`objects.form` / `objects.submission` instead of implementing the interfaces from scratch; create instances through
`WizardFormFactoryInterface` / `WizardSubmissionFactoryInterface`. Steps, fields and step fields are plain classes
without interfaces or factories (`@internal` since 0.6).
`WizardFormInterface` gained `getLocale()` / `setLocale()`; `BaseWizardForm` implements them.

**Field types.** The key moves to the attribute and `getKey()` is gone. Direct implementations of
`WizardFieldTypeHandlerInterface` add `getSupportedConditionOperators()`; `AbstractWizardFieldTypeHandler` provides
it.

```php
#[AsWizardFieldType('rating')]
final class RatingFieldTypeHandler extends AbstractWizardFieldTypeHandler
{
}
```

A handler registered by hand needs the tag `yiggle_form_wizard.field_type_handler` with a `key` attribute. Two
handlers with the same key fail the container build.

**Payment providers.** Use `#[AsPaymentProvider('acme')]` and drop `getAlias()` (by hand: tag
`yiggle_form_wizard.payment_provider` with an `alias` attribute). `startPayment(WizardSubmissionInterface)` becomes
`startPayment(SubmissionPayment $payment)`; store the transaction id with `$payment->setProviderReference()`. Return
`PaymentStatus::Refunded` only for a full refund and throw on lookup errors instead of returning `Failed`.

**Return URLs.** Custom `ReturnUrlServiceInterface` implementations take a host string instead of a `Request`, and
`buildSignedFinalUrl()` takes `string $submissionUuid` instead of `$status`. Signatures must include UriSigner's
`_expiration` parameter.

**Completion.** `WizardCompletionInterface` and `WizardManager` are gone: dispatch
`Submission\Application\Message\CompleteWizard` on the message bus. Creating the submission is internal; a completion
gate (`CompletionGateInterface`) decides whether it is held for payment.

**Notifications.** `WizardNotifierInterface`, `NotificationService` and the `yiggle_form_wizard.wizard_notifier` tag
are gone: listen to `WizardSubmissionCompletedEvent` or configure a webhook. Send mails through
`Mail\Application\Port\SubmissionMailerInterface::sendSubmissionMails()`.

**Other.**

- `EventBusInterface` is gone: inject `Symfony\Contracts\EventDispatcher\EventDispatcherInterface`.
- Services read the time from `Psr\Clock\ClockInterface`; tests can pass a `MockClock`.
- `FieldValueMapperInterface` and `WizardMountResolverInterface` are gone; mapping answers and resolving the wizard
  mount are internal.
- The receipt model is internal now.
- `WizardPaymentInitiatedEvent` and `WizardPaymentFailedEvent` carry the payment attempt.
- `EntityManager::getRepository()` for the bundle entities returns Doctrine's default repository; inject the
  repository interfaces instead.

## 0.4 to 0.5: reference

These tables compare v0.4.2 with 0.5.0. Look up a name you use in your own code, configuration, templates or translations. Every name is relative to `Yiggle\FormWizardBundle\` (classes) or `@YiggleFormWizard/` (templates).

### Classes

| v0.4.2 | 0.5.0 |
| --- | --- |
| `Application\Contract\EventBusInterface` | removed: inject `Symfony\Contracts\EventDispatcher\EventDispatcherInterface` |
| `Application\Contract\NotificationDispatcherInterface` | `Mail\Application\Port\SubmissionMailerInterface` (`sendSubmissionMails()`) |
| `Application\Contract\WizardCompletionInterface` | removed: dispatch `Submission\Application\Message\CompleteWizard` on the message bus |
| `Application\Contract\WizardFormRepositoryInterface` | `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Application\Contract\WizardPaymentInitiatorInterface` | `Commerce\Application\Payment\WizardPaymentInitiatorInterface` |
| `Application\Contract\WizardSubmissionCreatorInterface` | `Submission\Application\Flow\WizardSubmissionCreatorInterface` |
| `Application\Contract\WizardSubmissionRepositoryInterface` | `Submission\Domain\Repository\WizardSubmissionRepositoryInterface` |
| `Application\Data\WizardFlowData` | `Submission\Application\Flow\WizardFlowData` |
| `Application\DTO\Admin\WizardFormAggregateInput` | `Form\Application\Admin\WizardFormAggregateInput` |
| `Application\DTO\Admin\WizardReceiverInput` | `Form\Application\Admin\WizardReceiverInput` |
| `Application\DTO\Admin\WizardStepFieldInput` | `Form\Application\Admin\WizardStepFieldInput` |
| `Application\DTO\Admin\WizardStepInput` | `Form\Application\Admin\WizardStepInput` |
| `Application\Event\WizardCompletedEvent` | removed: it was never dispatched |
| `Application\Event\WizardPaymentFailedEvent` | `Commerce\Domain\Event\WizardPaymentFailedEvent` |
| `Application\Event\WizardPaymentInitiatedEvent` | `Commerce\Domain\Event\WizardPaymentInitiatedEvent` |
| `Application\Event\WizardSubmissionCompletedEvent` | `Submission\Domain\Event\WizardSubmissionCompletedEvent` |
| `Application\Event\WizardSubmissionCreatedEvent` | `Submission\Domain\Event\WizardSubmissionCreatedEvent` |
| `Application\Export\SubmissionCsvExporter` | `Submission\Application\Export\SubmissionCsvExporter` |
| `Application\MessageHandler\ProcessSubmissionHandler` | `Mail\Application\MessageHandler\SendConfirmationMailsHandler` |
| `Application\Payment\PaymentProviderRegistry` | `Commerce\Application\Payment\PaymentProviderRegistry` |
| `Application\Payment\PaymentProviderRegistryInterface` | `Commerce\Application\Payment\PaymentProviderRegistryInterface` |
| `Application\Security\ReturnUrlService` | `Submission\Infrastructure\Security\ReturnUrlService` |
| `Application\Security\ReturnUrlServiceInterface` | `Submission\Application\Security\ReturnUrlServiceInterface` |
| `Application\Service\FieldValueMapper` | `Submission\Application\FieldValue\FieldValueMapper` |
| `Application\Service\FieldValueMapperInterface` | `Submission\Application\FieldValue\FieldValueMapper` (no interface) |
| `Application\Service\NotificationService` | removed: listen to `WizardSubmissionCompletedEvent` or add a webhook |
| `Application\Service\PaymentStatusProcessor` | `Commerce\Application\Payment\PaymentStatusProcessor` |
| `Application\Service\PriceCalculator` | `Commerce\Application\Pricing\PriceCalculator` |
| `Application\Service\PriceCalculatorInterface` | `Form\Application\Pricing\PriceCalculatorInterface` |
| `Application\Service\ReceiptResolver` | `Submission\Application\Receipt\ReceiptResolver` |
| `Application\Service\WizardCompletionState` | `Submission\Application\Completion\WizardCompletionStateInterface` |
| `Application\Service\WizardManager` | removed: dispatch `Submission\Application\Message\CompleteWizard` on the message bus |
| `Application\Service\WizardPaymentInitiator` | `Commerce\Application\Payment\WizardPaymentInitiator` |
| `Application\Service\WizardSubmissionCreator` | `Submission\Application\Flow\WizardSubmissionCreator` |
| `Application\UseCase\CompleteWizard\CompleteWizard` | removed: this service is now the message `Submission\Application\Message\CompleteWizard`, handled by `CompleteWizardHandler` |
| `Application\UseCase\CompleteWizard\CompleteWizardRequest` | removed: dispatch `Submission\Application\Message\CompleteWizard` on the message bus |
| `Application\UseCase\CompleteWizard\CompleteWizardResult` | `Submission\Application\Completion\CompleteWizardResult` |
| `Application\View\WizardRenderVariant` | `Form\Domain\Model\WizardRenderVariant` |
| `Domain\Contract\Factory\WizardFieldFactoryInterface` | removed: `new WizardField($uuid)` |
| `Domain\Contract\Factory\WizardStepFactoryInterface` | removed: `new WizardStep($uuid)` |
| `Domain\Contract\Factory\WizardStepFieldFactoryInterface` | removed: `new WizardStepField($step, $field, $uuid)` |
| `Domain\Contract\Factory\WizardSubmissionFactoryInterface` | `Submission\Domain\Model\WizardSubmissionFactoryInterface` |
| `Domain\Contract\FieldType\AdminComplexityAwareInterface` | `Form\Domain\FieldType\AdminComplexityAwareInterface` |
| `Domain\Contract\FieldType\PriceAwareFieldTypeHandlerInterface` | `Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface` |
| `Domain\Contract\FieldType\ReceiptAwareFieldTypeHandlerInterface` | `Form\Domain\FieldType\ReceiptAwareFieldTypeHandlerInterface` |
| `Domain\Contract\FieldType\ReceiptTriggeringFieldTypeHandlerInterface` | `Form\Domain\FieldType\ReceiptTriggeringFieldTypeHandlerInterface` |
| `Domain\Contract\FieldType\WizardFieldTypeHandlerInterface` | `Form\Domain\FieldType\WizardFieldTypeHandlerInterface` |
| `Domain\Contract\FieldType\WizardFieldTypeRegistryInterface` | `Form\Domain\FieldType\WizardFieldTypeRegistryInterface` |
| `Domain\Contract\Model\WizardFieldInterface` | `Form\Domain\Model\WizardField` (no interface) |
| `Domain\Contract\Model\WizardFormInterface` | `Form\Domain\Model\WizardFormInterface` |
| `Domain\Contract\Model\WizardReceiptInterface` | `Form\Domain\Receipt\WizardReceiptInterface` |
| `Domain\Contract\Model\WizardStepFieldInterface` | `Form\Domain\Model\WizardStepField` (no interface) |
| `Domain\Contract\Model\WizardStepInterface` | `Form\Domain\Model\WizardStep` (no interface) |
| `Domain\Contract\Model\WizardSubmissionInterface` | `Submission\Domain\Model\WizardSubmissionInterface` |
| `Domain\Contract\Payment\PaymentProviderInterface` | `Commerce\Application\Payment\PaymentProviderInterface` |
| `Domain\Contract\WizardNotifierInterface` | removed, also the tag `yiggle_form_wizard.wizard_notifier`: listen to `WizardSubmissionCompletedEvent` or add a webhook |
| `Domain\Entity\WizardField` | `Form\Domain\Model\WizardField` |
| `Domain\Entity\WizardForm` | `Form\Domain\Model\WizardForm` |
| `Domain\Entity\WizardStep` | `Form\Domain\Model\WizardStep` |
| `Domain\Entity\WizardStepField` | `Form\Domain\Model\WizardStepField` |
| `Domain\Entity\WizardSubmission` | `Submission\Domain\Model\BaseWizardSubmission` (mapped superclass); the entity is `Submission\Domain\Model\WizardSubmission` |
| `Domain\Model\ReceiptGroup` | `Form\Domain\Receipt\ReceiptGroup` |
| `Domain\Model\ReceiptGroupItem` | `Form\Domain\Receipt\ReceiptGroupItem` |
| `Domain\Model\ReceiptLine` | `Form\Domain\Receipt\ReceiptLine` |
| `Domain\Model\WizardReceipt` | `Form\Domain\Receipt\WizardReceipt` |
| `Domain\Payment\PaymentMode` | `Commerce\Domain\Model\PaymentMode` |
| `Domain\Payment\PaymentStatus` | `Commerce\Domain\Model\PaymentStatus` |
| `Infrastructure\DataStorage\MergingSessionDataStorage` | `Submission\UserInterface\Form\Flow\MergingSessionDataStorage` |
| `Infrastructure\Factory\WizardFieldFactory` | removed: `new WizardField($uuid)` |
| `Infrastructure\Factory\WizardStepFactory` | removed: `new WizardStep($uuid)` |
| `Infrastructure\Factory\WizardStepFieldFactory` | removed: `new WizardStepField($step, $field, $uuid)` |
| `Infrastructure\Factory\WizardSubmissionFactory` | `Submission\Infrastructure\Doctrine\WizardSubmissionFactory` |
| `Infrastructure\FieldType\AbstractWizardFieldTypeHandler` | `Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler` (0.6: `Form\Domain\FieldType\AbstractWizardFieldTypeHandler`) |
| `Infrastructure\FieldType\AsWizardFieldType` | `Form\Application\FieldType\AsWizardFieldType` (0.6: `Form\Domain\FieldType\AsWizardFieldType`) |
| `Infrastructure\FieldType\Handler\CheckboxFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\CheckboxFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\CheckboxWithPriceFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\CheckboxWithPriceFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\ChoiceWithPriceFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\DateFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\DateFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\EmailFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\EmailFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\IntegerFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\IntegerFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\NumberFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\NumberFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\RadioWithPriceFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\RadioWithPriceFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\RepeatableGroupFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\RepeatableGroupFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\TelFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\TelFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\TextareaFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\TextareaFieldTypeHandler` |
| `Infrastructure\FieldType\Handler\TextFieldTypeHandler` | `Submission\UserInterface\FieldType\Handler\TextFieldTypeHandler` |
| `Infrastructure\FieldType\WizardFieldTypeRegistry` | `Form\Application\FieldType\WizardFieldTypeRegistry` |
| `Infrastructure\Notification\EmailNotifier` | `Mail\Infrastructure\Symfony\SubmissionMailer` (inject `SubmissionMailerInterface`) |
| `Infrastructure\Payment\Attribute\AsPaymentProvider` | `Commerce\Infrastructure\Symfony\AsPaymentProvider` (0.6: `Payment\Application\AsPaymentProvider`) |
| `Infrastructure\Payment\Mollie\MollieClientFactory` | `Commerce\Infrastructure\Mollie\MollieClientFactory` |
| `Infrastructure\Payment\Provider\MollieProvider` | `Commerce\Infrastructure\Mollie\MollieProvider` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardFieldRepository` | removed: load fields through `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository` | `Form\Infrastructure\Doctrine\WizardFormRepository` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardStepFieldRepository` | removed: load step fields through `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardStepRepository` | removed: load steps through `Form\Domain\Repository\WizardFormRepositoryInterface` |
| `Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository` | `Submission\Infrastructure\Doctrine\WizardSubmissionRepository` |
| `Infrastructure\Sulu\Admin\Controller\WizardFormAdminController` | `Form\UserInterface\Controller\Admin\WizardFormAdminController` |
| `Infrastructure\Sulu\Admin\Controller\WizardSubmissionExportController` | `Submission\UserInterface\Controller\Admin\WizardSubmissionExportController` |
| `Infrastructure\Sulu\Admin\FormWizardAdmin` | `Form\Infrastructure\Sulu\Admin\FormAdmin`, plus one `Admin` per context |
| `Infrastructure\Sulu\Admin\FormWizardKeys` | `Form\Application\Admin\FormAdminKeys`, plus one `<Context>AdminKeys` per context |
| `Infrastructure\Sulu\Admin\Metadata\FieldMetadataFactory` | `Form\Infrastructure\Sulu\Metadata\FieldMetadataFactory` |
| `Infrastructure\Sulu\Admin\Metadata\WizardFieldMetadataVisitor` | `Form\Infrastructure\Sulu\Metadata\WizardFieldMetadataVisitor` |
| `Infrastructure\Sulu\Admin\Provider\EmailFieldProvider` | `Form\Infrastructure\Sulu\Admin\EmailFieldProvider` |
| `Infrastructure\Sulu\Admin\Provider\PaymentProviderValuesProvider` | `Commerce\Infrastructure\Sulu\PaymentProviderValuesProvider` |
| `Infrastructure\Sulu\Admin\Provider\RenderVariantProviderValuesProvider` | `Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider` |
| `Infrastructure\Sulu\Admin\Resource\WizardFormResource` | `Form\UserInterface\Admin\Resource\WizardFormResource` |
| `Infrastructure\Sulu\Admin\Resource\WizardStepFieldResource` | `Form\UserInterface\Admin\Resource\WizardStepFieldResource` |
| `Infrastructure\Sulu\Admin\Resource\WizardStepResource` | `Form\UserInterface\Admin\Resource\WizardStepResource` |
| `Infrastructure\Sulu\Admin\Service\WizardFormAggregateUpdater` | `@internal`; see *Admin writes* above |
| `Infrastructure\Sulu\Content\PropertyResolver\WizardSelectionPropertyResolver` | `Form\Infrastructure\Sulu\Content\WizardSelectionPropertyResolver` |
| `Infrastructure\Sulu\Content\ResourceLoader\WizardResourceLoader` | `Form\Infrastructure\Sulu\Content\WizardResourceLoader` |
| `Infrastructure\Symfony\Serializer\WizardFieldDenormalizer` | `Form\Infrastructure\Symfony\Serializer\WizardFieldDenormalizer` |
| `Infrastructure\Symfony\SymfonyEventBus` | removed: inject `Symfony\Contracts\EventDispatcher\EventDispatcherInterface` |
| `Message\ProcessSubmission` | `Submission\Application\Message\ProcessSubmission` (old name kept as `class_alias`, removed in 2.0) |
| `Presentation\Web\Controller\PaymentWebhookController` | `Commerce\UserInterface\Controller\Website\PaymentWebhookController` |
| `Presentation\Web\Controller\ReceiptPreviewController` | `Commerce\UserInterface\Controller\Website\ReceiptPreviewController` |
| `Presentation\Web\Controller\WizardContentController` | `Submission\UserInterface\Controller\Website\WizardContentController` |
| `Presentation\Web\Controller\WizardController` | `Submission\UserInterface\Controller\Website\WizardController` |
| `Presentation\Web\EventSubscriber\WizardReturnListener` | `Commerce\UserInterface\EventSubscriber\WizardReturnListener` |
| `Presentation\Web\Form\Flow\WizardFlowType` | `Submission\UserInterface\Form\Flow\WizardFlowType` |
| `Presentation\Web\Form\Receipt\ReceiptTriggerDecider` | `Commerce\UserInterface\Form\ReceiptTriggerDecider` |
| `Presentation\Web\Form\Type\DynamicWizardStepType` | `Submission\UserInterface\Form\Type\DynamicWizardStepType` |
| `Presentation\Web\Form\Type\WizardNavigatorType` | `Submission\UserInterface\Form\Type\WizardNavigatorType` |
| `Presentation\Web\Form\Type\WizardRepeatableGroupType` | `Submission\UserInterface\Form\Type\WizardRepeatableGroupType` |
| `Presentation\Web\Form\Type\WizardRepeatableRowType` | `Submission\UserInterface\Form\Type\WizardRepeatableRowType` |
| `Presentation\Web\Service\WizardRuntime` | `Submission\UserInterface\Flow\WizardRuntime` |
| `Presentation\Web\Service\WizardRuntimeResult` | `Submission\UserInterface\Flow\WizardRuntimeResult` |
| `Presentation\Web\WizardMount\HybridWizardMountResolver` | `Submission\UserInterface\WizardMount\HybridWizardMountResolver` |
| `Presentation\Web\WizardMount\WizardMount` | `Submission\UserInterface\WizardMount\WizardMount` |
| `Presentation\Web\WizardMount\WizardMountResolverInterface` | `Submission\UserInterface\WizardMount\HybridWizardMountResolver` (no interface) |
| `Support\Money\ConvertsMoney` | `Shared\Domain\Money\ConvertsMoney` |
| `Support\PHPStan\Types` | `Shared\Domain\Types` |

`YiggleFormWizardBundle` stays where it is.

### Configuration (`yiggle_form_wizard`)

| v0.4.2 | 0.5.0 |
| --- | --- |
| `enable_sulu` (default `true`) | `enable_sulu` (default `null`: on when `SuluAdminBundle` is registered; `true` without it is a configuration error) |
| `notifiers.email.default_from_email`, `default_from_name` | unchanged |
| `payment.mollie.api_key`, `webhook_url_base` | `commerce.payment.mollie.…`; the old path is deprecated but still read |
| `notifiers.payment.mollie.…` (written by Flex recipe 0.2) | `commerce.payment.mollie.…`; the old path is deprecated but still read |
| `payment.mollie.enabled` (default `true`) | `commerce.payment.mollie.enabled` (default `null`: on when an API key is set; `true` without a key is a configuration error) |

New options, all with defaults: `objects`, `mail`, `uploads`, `limits`, `theme`, `page_template`, `processing`, `capacity`, `retention`, `spam_protection` (honeypot and rate limits on by default), `captcha`, `commerce.enabled`, `commerce.payment.fake`. Run `bin/console config:dump-reference yiggle_form_wizard` for the full tree.

### Templates

| v0.4.2 | 0.5.0 |
| --- | --- |
| `components/wizard/_widget.html.twig`, `_widget_inner.html.twig`, `_header.html.twig`, `_fields.html.twig`, `_actions.html.twig`, `_sidebar.html.twig`, `_success.html.twig`, `_summary_details.html.twig` | `submission/wizard/…` |
| `components/wizard/_content.html.twig` | removed: `submission/wizard/_step_intro.html.twig` renders the step title and intro |
| `components/wizard/variants/card.html.twig`, `inline.html.twig` | `submission/wizard/variants/…` |
| `components/wizard/_receipt.html.twig` | `commerce/wizard/_receipt.html.twig` |
| `components/wizard/_receipt_mobile_body.html.twig` | `commerce/wizard/_receipt_mobile.html.twig` |
| `form/wizard_theme.html.twig` | `submission/form/wizard_theme.html.twig` |
| `pages/wizard_page.html.twig` | `submission/pages/wizard_page.html.twig` |
| `streams/validation/field.stream.html.twig` | `submission/streams/validation/field.stream.html.twig` |
| `streams/receipt/update.stream.html.twig` | `commerce/streams/receipt/update.stream.html.twig` |
| `emails/wizard_mail.html.twig` | `mail/emails/wizard_mail.html.twig` (plus a new `wizard_mail.txt.twig`) |

The markup changed with the move: copy the new template and apply your changes again instead of renaming your override. These CSS classes are gone: `yw-content`, `yw-header-top`, `yw-progress-fill`, `yw-receipt-head`, `yw-receipt-toggle`, `yw-mobile-total-label`.

### Translation keys

Every key got a context prefix. Apply the first row that matches, in this order. The domain names (`yiggle_form_wizard`, `admin`) and the `yiggle_form_wizard.` root stay the same.

Website (`translations/yiggle_form_wizard.*.yaml`):

| v0.4.2 (`yiggle_form_wizard.`) | 0.5.0 (`yiggle_form_wizard.`) |
| --- | --- |
| `wizard.receipt.discount` | `commerce.receipt.discount` |
| `wizard.discount_code`, `wizard.discount_code_help` | `commerce.discount_code.label`, `commerce.discount_code.help` |
| `wizard.receipt.*` | `form.receipt.*` |
| `wizard.*` | `submission.wizard.*` |
| `validation.age.*`, `validation.repeatable_group.*` | `form.validation.age.*`, `form.validation.repeatable_group.*` |
| `validation.file.*` | `upload.validation.*` |
| `validation.discount_*` | `commerce.validation.discount_*` |
| `validation.*` | `submission.validation.*` |
| `capacity.*` | `submission.capacity.*` |
| `submission_status.*` | `submission.status.*` |
| `export.yes`, `export.no` | `form.value.yes`, `form.value.no` |
| `export.payment_status` | `commerce.csv.payment_status` |
| `export.*` | `submission.csv.*` |
| `admin.field.tel.invalid_format`, `admin.field.email.invalid_format` | `form.validation.tel_format`, `form.validation.email_format` |
| `admin.field.date.*`, `admin.field.range.*` | `form.validation.date.*`, `form.validation.range.*` |
| `field.checkbox.receipt.default_label` | `form.receipt.checkbox_label` |
| `field.radio.receipt.true_label`, `false_label` | `form.receipt.radio_yes`, `form.receipt.radio_no` |
| `field.choice.select_option` | `form.choice.select_option` |
| `file_upload.*` | `upload.*` |
| `email.status.*` | `commerce.payment_status.*` |
| `email.status_mail.*` | `mail.status_mail.*` |
| `email.pay_now`, `email.payment_status` | `commerce.mail.pay_now`, `commerce.mail.payment_status` |
| `email.*` | `mail.*` |
| `payment.*`, `payment_fake.*`, `payment_retry.*` | `commerce.payment.*`, `commerce.payment_fake.*`, `commerce.payment_retry.*` |

Removed without a successor: the text now comes from the form settings, the validator or the admin domain:
`choice.placeholder`, `current_step`, `dynamic_form_wizard`, `enabled`, `field.expanded`, `field.max`, `field.min`, `field.multiple`, `field.options`, `field.placeholder`, `field.rows`, `field.type.checkbox`, `field.type.choice`, `field.type.date`, `field.type.email`, `field.type.integer`, `field.type.tel`, `field.type.text`, `field.type.textarea`, `field.width`, `fields`, `form_wizard.navigation`, `form_wizard.success`, `mail.admin.default_subject`, `navigation.forms`, `payment_mode`, `payment.redirecting`, `receipt.empty`, `receipt.success.cta`, `receipt.title`, `receipt.total`, `step`, `step_title`, `steps`, `submit_label`, `success_text`, `success.link_label`, `title`, `validation.email_invalid`, `validation.max_number`, `validation.min_number`, `validation.must_accept`, `website_configuration`, `webspace`, `wizard.back_home`, `wizard.current_step`, `wizard.default_title`, `wizard.payment.redirecting`, `wizard.step`, `wizard.step_instruction`, `wizard.steps`, `wizard.success_default_text`, `wizard.success_title`, `wizard.success.cta`, `wizard.success.text`, `wizard.success.title`, `wizard.summary.subtitle`, `wizard.summary.title`.

Admin (`translations/admin.*.yaml`):

| v0.4.2 (`yiggle_form_wizard.`) | 0.5.0 (`yiggle_form_wizard.`) |
| --- | --- |
| `admin.choices.*` | `form.email.choices.*` |
| `admin.field.*`, `admin.email.*`, `admin.condition.*`, `admin.mail_variables.*` | `form.field.*`, `form.email.*`, `form.condition.*`, `form.mail_variables.*` |
| `admin.show_receipt`, `admin.payment_mode`, `admin.payment_provider*`, `admin.fixed_amount`, `admin.currency`, `admin.payment_pending*`, `admin.payment_failed*`, `admin.discount_codes_enabled*` | `commerce.` + the same rest |
| `admin.retention.*` | `submission.retention.*` |
| `admin.test_mail.*`, `admin.mail_preview.*` | `mail.test_mail.*`, `mail.preview.*` |
| `admin.webhooks.*` | `webhook.settings.*` |
| other `admin.*` | `form.*` |
| `discount_codes.*` | `commerce.discount_codes.*` |
| `submissions.*` | `submission.*` |
| `export.*` | `submission.export.*` |
| `webhook_attempts.*` | `webhook.attempts.*` |
| `navigation.processing` | `processing.navigation` |
| `forms`, `navigation.*`, `tabs.*`, `choices.*` | `form.` + the same key |
| `processing.*` | unchanged |

### Events

The event names are the same; only the namespaces moved (see Classes). `WizardCompletedEvent` is removed: v0.4.2 never dispatched it. Listeners that type-hint the class only need the new `use` statement. When each event fires and what it carries:
[Events](docs/developer/extending/events.md).

| Event (0.5.0) | Payload change since v0.4.2 |
| --- | --- |
| `Submission\Domain\Event\WizardSubmissionCreatedEvent` | none |
| `Submission\Domain\Event\WizardSubmissionCompletedEvent` | none |
| `Commerce\Domain\Event\WizardPaymentInitiatedEvent` | adds `SubmissionPayment $payment` |
| `Commerce\Domain\Event\WizardPaymentFailedEvent` | adds `?SubmissionPayment $payment` (default `null`) |

### Messenger

| Message (0.5.0) | v0.4.2 | Routing |
| --- | --- | --- |
| `Submission\Application\Message\ProcessSubmission` | `Message\ProcessSubmission` (alias until 2.0, so queued messages still arrive) | async; rename the class in your `routing` |
| `Mail\Application\Message\SendStatusMail` | new | async (the payment reminder is a delayed message) |
| `Webhook\Application\Message\SendWebhook` | new | async |
| `Submission\Application\Message\CompleteWizard` | new; replaces `WizardManager` | must stay synchronous: do not route it, also not through `'*'` |
| `Submission\Application\Message\PurgeExpiredSubmissions` | new | Scheduler message; leave it on the scheduler transport |

v0.4.2 handled `ProcessSubmission` in `Application\MessageHandler\ProcessSubmissionHandler`. 0.5.0 sends the mails in `Mail\Application\MessageHandler\SendConfirmationMailsHandler`.

### Stimulus controllers

| v0.4.2 | 0.5.0 |
| --- | --- |
| `controllers.json`: `form-validation` and `receipt-trigger`, both `enabled: false` | `condition`, `field-validation`, `receipt-trigger`, `repeatable` (eager) and `captcha` (lazy), all enabled |
| `controllers/field_validation_controller.js` | `controllers/submission/field_validation_controller.js` |
| `controllers/receipt_trigger_controller.js` | `controllers/commerce/receipt_trigger_controller.js` |
| `controllers/yw_repeatable_controller.js` | `controllers/submission/repeatable_controller.js` |

In v0.4.2, `controllers.json` named the validation controller `form-validation` while the templates used `field-validation`. Hosts that patched this by hand can drop the patch. Hosts that registered controllers themselves with `app.register()` can remove that, because Symfony UX loads them from `controllers.json`.

### Sulu admin JavaScript

`admin/index.js` stays the entry point and the registry key `yiggle_form_wizard.export` is unchanged. `admin/toolbarActions/ExportToolbarAction.js` moved to `admin/submission/ExportToolbarAction.js`. New registrations: field types `fw_condition`, `fw_uuid`, `fw_mail_subject`, `fw_mail_text`; toolbar actions `yiggle_form_wizard.test_mail`, `mail_preview`, `open_submission`, `resend_confirmation`, `retry_failed_message`; view `yiggle_form_wizard.processing_overview`; a CKEditor plugin for mail variables. Rebuild the admin after upgrading.
