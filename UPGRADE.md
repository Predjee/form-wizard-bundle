# Upgrading

## 0.5 to 0.6: steps

0.6 adds tables but changes no Messenger message, and every configuration option keeps its default except the sender
name (*Yiggle Hive* instead of *Yiggle Form Wizard* while `default_from_name` is unset); `payment` and
`notifiers.payment`, deprecated in 0.5, are gone. The bundle now
requires `symfony/lock`, plus `symfony/intl`, `symfony/expression-language` and `cmsig/seal`, which Sulu 3 already
installs. Editors get the visual form builder and the reorganised form tabs once you rebuild the Sulu admin. Code that
only uses `@api` types needs no change unless it hooks into the admin screens; see
[breaking changes](#05-to-06-breaking-changes) below.

1. **Back up the database.** Restoring the backup is the way back (see [recovery](#05-to-06-recovery)).
2. **Wait until no payment is open.** The payment webhook moves to a new URL, so a payment started before the
   upgrade is not confirmed afterwards (see [website names](#05-to-06-website-names)).
3. **Drain Messenger.** Stop the workers and let the async transports run empty (`bin/console messenger:stats`
   shows 0).
4. **Composer.** The package is now `yiggle/hive-bundle`: follow [Yiggle Hive](#05-to-06-yiggle-hive) for the
   package, the bundle class and the admin package path.
5. **Configuration.** Move `payment` or `notifiers.payment` under `commerce.payment`: Symfony rejects an option it
   does not know. Payments are off by default now: a site whose forms have prices or take payments sets
   `yiggle_hive.commerce.enabled: true`, or those forms become free (`yiggle:hive:check` reports them).
6. **Website names.** Rename the bundle's URLs, webhook headers, template paths, form theme blocks and CSS classes
   in your templates, styles, scripts and webhook receivers (see [website names](#05-to-06-website-names)).
7. **Database.** Run `bin/console doctrine:migrations:migrate`. The one bundle migration of this release,
   `Version20261215120000`, in order:
   - adds the new permissions to the roles that had the matching access (see
     [permissions per task](#05-to-06-permissions-per-task));
   - adds `claimed_at` to the sent-mail log, makes `sent_at` nullable and logs the organisation mail of every
     confirmed submission as `admin_notification` (see [PHP API](#05-to-06-php-api));
   - adds the empty commerce tables (discount code series, orders and their lines, tax rates, shop settings,
     invoices, refunds, reservations) and new columns whose defaults keep today's behaviour; existing discount codes
     keep working unchanged. There is no backfill: submissions placed before the update keep recalculating their
     receipt from the current form (see [PHP API](#05-to-06-php-api));
   - rewrites the *VAT rate* of price fields from `21`/`9`/`0` to `standard`/`reduced`/`zero` (`exempt` stays).
     Totals do not change; the old values are no longer read, so imports and code that still send them need the
     category (see [PHP API](#05-to-06-php-api));
   - moves the payment mode to how visitors pay (ADR 025): `none` becomes `offline`, `required`, `afterward` and the
     0.4 `fixed` become `online`. Every form keeps what it did: a form without prices stays free, a form with prices
     and no payment keeps showing them and now says visitors pay in cash or by transfer;
   - rewrites the field type key `wizard_repeatable_group` to `repeatable_group`, and the variable chips in mail
     texts from `data-fw-variable` to `data-hive-variable`;
   - turns on *Follow up each submission* for every form with a handled submission; other forms start without it;
   - renames every `fw_*` table to `hive_*` and moves role grants, per-form permissions, activities, trash and page
     references to the new names (see [Yiggle Hive](#05-to-06-yiggle-hive)).

   It has no `down()` step: restoring the backup is the way back.
8. **Sulu admin.** Refresh the copied `file:` admin package (`cd assets/admin && npm install`), then run
   `bin/adminconsole sulu:admin:update-build`.
9. **Cache and workers.** Run `bin/console cache:clear`, restart the Messenger workers and run
   `bin/console yiggle:hive:check`; it reports an admin build without the builder.
10. **Roles.** In *Settings > User roles*, narrow the new *Integrations*, *Payment* and *Export submissions*
   permissions where a role should not have them.
11. **Admin search.** Run `bin/adminconsole cmsig:seal:reindex --index=admin` once, so existing forms show up in
   Sulu's admin search. Forms created or changed afterwards are indexed on save. Also clear the HTTP cache once
   (Symfony's HTTP cache: empty `var/cache/<env>/http_cache`; otherwise purge your proxy), as pages with a form
   were tagged with the old resource key.

### 0.5 to 0.6: breaking changes

Only code that changes the admin screens, sites that load the bundle stylesheet, code that compares payment modes and
code that reads the bundle tables or names its security contexts are affected; apart from the payment mode, stored
values and the admin API payload do not change. The tables,
security contexts and admin API paths are renamed (see [Yiggle Hive](#05-to-06-yiggle-hive)).

- The security contexts are listed under *Yiggle Hive* in *Settings > User roles* (was *Form Wizard*). A host admin
  that adds its own contexts to the `Form Wizard` group now gets a group of its own; use `Yiggle Hive` to keep them
  together.
- Host XML for the settings tabs and `WizardFormAdminSectionInterface` are replaced by settings sections in PHP
  ([form settings](#05-to-06-form-settings)).
- Host XML for the bundle's admin lists and forms is no longer read; decorate the PHP list or form instead
  ([form settings](#05-to-06-form-settings)).
- Steps, fields and step fields and the mail, availability and completion settings of a form are `@internal`, and
  so are the `FormInterface` methods that return or take them ([PHP API](#05-to-06-php-api)).
- Removing a step field from its step no longer deletes it ([PHP API](#05-to-06-php-api)).
- The *Submissions* tab is an inbox instead of a Sulu table. Values added with `SubmissionListColumnInterface` still
  arrive in the list response but are no longer shown as columns, and a decorator of the `fw_submissions_list` admin
  list no longer changes the screen. The admin toolbar actions `yiggle_form_wizard.export`,
  `yiggle_form_wizard.open_submission` and `yiggle_form_wizard.resend_confirmation` are gone; the inbox has them
  built in.
- `SubmissionRepositoryInterface::remove()` no longer flushes ([PHP API](#05-to-06-php-api)).
- On a form that does not follow up its submissions, `PUT /admin/api/hive/submissions/{uuid}` answers 422 to a
  `handled` flag and the list answers 400 to `filter[handled]`. Leave out `handled` to save only the internal note.
- The form payload no longer returns `published` and `enabled`, and the forms list column `enabled` is now `status`
  ([PHP API](#05-to-06-php-api)).
- A form created through the admin API is a draft unless the request sends `status: online`, and a form without
  questions cannot be set online ([PHP API](#05-to-06-php-api)).
- The queue no longer sends a submission's mails through `SubmissionMailerInterface::sendSubmissionMails()`, so a
  decorator of that method no longer changes them ([PHP API](#05-to-06-php-api)).
- The bundle stylesheet moved into cascade layers, so host CSS outside a layer now always wins
  ([stylesheet](#05-to-06-stylesheet)).
- The success page shows the cost overview with `pricing/order_summary/_order_summary.html.twig` instead of
  `submission/flow/_summary_details.html.twig`, and `pricing/flow/_receipt.html.twig` now only includes that
  summary. An override of either partial no longer changes the success page or the receipt; move it into a block of
  the order summary ([order summary](docs/developer/extending/templates.md#order-summary)). Overrides of
  `_sidebar.html.twig`, `_receipt_mobile.html.twig` or the receipt stream should pass `hiveForm` on to `_receipt.html.twig`,
  so amounts follow the form's language.
- `PaymentMode` has the cases `Offline` and `Online` (ADR 025); `None`, `Required` and `Afterward` are gone, and the
  admin API takes `paymentMode: offline|online`. Whether a form costs money follows from its prices, not from the
  mode: code that compared with `PaymentMode::None` checks the form's prices instead, and code that compared with
  `PaymentMode::Required` compares with `PaymentMode::Online`. A form paid online cannot go online, or stay online after a save, without a payment provider that is
  ready. The CSV export shows the amounts of every form with prices; the payment status column stays for forms
  paid online.
- `{{reference}}` in mails, the webhook key `submission.reference`, the export column *Reference* (was *Reference ID*)
  and the inbox show the short reference such as `K7M4-Q2XP` instead of the UUID. A webhook receiver that stored
  `submission.reference` as the submission's id reads `submission.id` instead. A Mollie payment is described as the
  form title and the reference instead of `Order #<uuid>`.
- `capacity.reservation_minutes` accepts at most `1440` (one day); a higher value stops the container from building.
- A place held for an open payment is given back as soon as that payment fails, expires or is cancelled, instead of
  after `capacity.reservation_minutes`. Starting the payment again checks for a free place first
  ([availability](docs/developer/extending/availability.md)).
- The `Commerce`, `Mail` and `Webhook` namespaces are gone: their types live in `Pricing`, `Discount`, `Tax`,
  `Payment`, `Ordering` and `Notification`, and their templates moved with them ([contexts](#05-to-06-contexts)).
- The admin view `yiggle_form_wizard.root` (`#/form-wizard`) is gone; the forms list `yiggle_hive.forms_list` has no
  parent. A view that used the root as its parent to add a tab next to the forms list no longer shows; give it a menu
  item of its own instead. The *Webhook log* tab is gone and its address `#/forms/{id}/webhook-log` leads nowhere.
- The options `payment` and `notifiers.payment` are removed; payment options live under `commerce.payment`.

### 0.5 to 0.6: recovery

- **Something else goes wrong.** Restore the database backup, run `composer remove yiggle/hive-bundle` and
  `composer require yiggle/form-wizard-bundle:^0.5`, put the old bundle class back in `config/bundles.php`,
  refresh the admin package and rebuild the admin. The 0.6 migration has no `down()` step: the backup is the way
  back.

## 0.5 to 0.6: Yiggle Hive

The package is renamed to Yiggle Hive, as it now holds more than forms
([ADR 023](docs/adr/023-one-package-with-catalog-and-shop.md)). The `Wizard…` class names, the `make:wizard-*`
makers, the Twig functions and every name on the website follow too (see [domain names](#05-to-06-domain-names) and
[website names](#05-to-06-website-names)).

| What | 0.5 | 0.6 |
|------|-----|-----|
| Composer package | `yiggle/form-wizard-bundle` | `yiggle/hive-bundle` |
| Root namespace | `Yiggle\FormWizardBundle\` | `Yiggle\Hive\` |
| Bundle class | `Yiggle\FormWizardBundle\YiggleFormWizardBundle` | `Yiggle\Hive\YiggleHiveBundle` |
| Twig namespace | `@YiggleFormWizard` | `@YiggleHive` |
| Template overrides | `templates/bundles/YiggleFormWizardBundle/` | `templates/bundles/YiggleHiveBundle/` |
| Configuration key | `yiggle_form_wizard:` | `yiggle_hive:` |
| Service ids, parameters, tags | `yiggle_form_wizard.*` | `yiggle_hive.*` |
| Translation domain | `yiggle_form_wizard` (keys `yiggle_form_wizard.*`) | `yiggle_hive` (keys `yiggle_hive.*`) |
| Admin translation keys (`admin` domain) | `yiggle_form_wizard.*` | `yiggle_hive.*` |
| Asset package (Stimulus and Sulu admin) | `@yiggle/form-wizard-bundle` | `@yiggle/hive-bundle` |
| Stimulus identifiers | `yiggle--form-wizard-bundle--*` | `yiggle--hive-bundle--*` |
| Stylesheet | `yiggle/form-wizard-bundle/form_wizard.css` | `yiggle/hive-bundle/hive.css` |
| Database tables, their indexes and foreign keys | `fw_*` (`fw_forms`, `fw_submission`, …) | `hive_*` (`hive_forms`, `hive_submission`, …) |
| Security contexts | `yiggle.dynamic_form_wizard`, `yiggle.dynamic_form_wizard_*` | `yiggle.hive.forms`, `yiggle.hive.*` |
| Admin API paths | `/admin/api/fw/…` | `/admin/api/hive/…` |
| Admin route names, resource keys, list keys and form keys | `fw_*` (`fw_forms`, `fw_forms_list`, `fw_form_<tab>`) | `hive_*` |
| Console commands | `yiggle:form-wizard:check`, `:validate`, `:purge`, `:purge-uploads`, `:personal-data` | `yiggle:hive:check`, `:validate`, `:purge`, `:purge-uploads`, `:personal-data` |
| Debug command | `debug:form-wizard` | `debug:hive` |

**Required.**

Before you deploy 0.6, let the Messenger workers empty the bundle's queues: 0.6 cannot read a message queued under a
class name from before the rename.

1. In `composer.json`, replace `"yiggle/form-wizard-bundle" by `"yiggle/hive-bundle": "^0.6"` and run
   `composer update yiggle/hive-bundle`. The new package replaces the old one, so nothing else may require both.
2. In `config/bundles.php`, register `Yiggle\Hive\YiggleHiveBundle::class => ['all' => true]`.
3. The package now installs into `vendor/yiggle/hive-bundle` and its admin package is `@yiggle/hive-bundle`. In
   `assets/admin/package.json`, replace the `@yiggle/form-wizard-bundle` dependency by
   `"@yiggle/hive-bundle": "file:../../vendor/yiggle/hive-bundle/assets/admin/"`, in `assets/admin/app.js` write
   `import '@yiggle/hive-bundle';`, then run `npm install` and rebuild the admin.
4. In `assets/controllers.json`, rename the key `@yiggle/form-wizard-bundle` to `@yiggle/hive-bundle` (keeping your
   settings), then run `bin/console yiggle:hive:install` to register any controller still missing. In your route
   imports (Flex recipe 0.2 created `config/routes/yiggle_form_wizard*.yaml`), write `@YiggleHiveBundle` instead of
   `@YiggleFormWizardBundle` and the type `yiggle_hive` instead of `yiggle_form_wizard`. The bundle's templates use
   the Stimulus identifiers `yiggle--hive-bundle--*`; rename `yiggle--form-wizard-bundle--*` in your own markup or
   template overrides (in `data-controller`, `data-action` or a `data-…-target`/`-value` attribute).
5. The bundle has no Flex recipe any more and needs no configuration file. If your `config/packages/yiggle_hive.yaml`
   (or the old `yiggle_form_wizard.yaml`) only reads the sender and Mollie settings from `YIGGLE_FORM_WIZARD_*`
   variables, you may delete it and rename the variables in `.env.local` to `YIGGLE_HIVE_DEFAULT_FROM_EMAIL`,
   `YIGGLE_HIVE_DEFAULT_FROM_NAME`, `YIGGLE_HIVE_MOLLIE_API_KEY` and `YIGGLE_HIVE_MOLLIE_WEBHOOK_URL_BASE`, which
   the bundle reads by default. A file that sets these options keeps working as it is.
6. If `config/packages/doctrine_migrations.yaml` maps `Yiggle\FormWizardBundle\Migrations` to
   `vendor/yiggle/form-wizard-bundle/migrations` (Flex recipe 0.2 did), remove that line: the directory is gone, and a
   host mapping wins over the bundle's own. The bundle registers both its migration namespaces itself.
7. If you override bundle translations, move them: `translations/yiggle_form_wizard.<locale>.yaml` becomes
   `yiggle_hive.<locale>.yaml`, and keys under `yiggle_form_wizard:` (also in your `admin.<locale>.yaml`) move under
   `yiggle_hive:`. Symfony has no fallback from one domain or key to another, so old overrides are silently ignored.

8. Rename the classes in your code with the Rector set the bundle ships. Add it to your `rector.php`, run Rector and
   review the diff:

   ```php
   ->withSets([__DIR__ . '/vendor/yiggle/hive-bundle/rector/hive-rename.php'])
   ```

   It also renames the 0.5 names of the moved and renamed types (see [contexts](#05-to-06-contexts) and
   [domain names](#05-to-06-domain-names)). Add `->withImportNames()` if you prefer `use` statements over fully
   qualified names. Rector does not see strings, so also rename the message classes in `framework.messenger.routing`
   and a Sulu page template's `<controller>`.
9. Move template overrides from `templates/bundles/YiggleFormWizardBundle/` to `templates/bundles/YiggleHiveBundle/`
   and write `@YiggleHive/` instead of `@YiggleFormWizard/` in your own templates.
10. Rename the configuration key `yiggle_form_wizard:` to `yiggle_hive:` (and the file
    `config/packages/yiggle_form_wizard.yaml`), and service ids, parameters (`%yiggle_form_wizard.…%`) and service
    tags from `yiggle_form_wizard.` to `yiggle_hive.`.
11. Link the stylesheet as `asset('yiggle/hive-bundle/hive.css')`.
12. Call the console commands by their new names in cron jobs, Supervisor configs, deploy and CI scripts
    (`yiggle:form-wizard:purge` becomes `yiggle:hive:purge`, and so on, see the table).

None of the old names keeps working: there are no aliases, so a name you miss fails with Symfony's own error (unknown
class, configuration key, command or Twig function).

**Database, roles and admin API.** The migration `Version20261215120000` renames the tables and moves the Sulu rows
that name the bundle; nothing to do unless your own code depends on the old names, which have no alias:

- Own queries, views or reports on `fw_*` tables: use the `hive_*` names.
- Own Doctrine mappings on the bundle tables (an extended form or submission entity): set
  `#[ORM\Table(name: 'hive_forms')]` or `'hive_submission'`. Own tables with a foreign key to a bundle table keep it;
  the database follows the rename.
- Own role setup (fixtures, a provisioning script, `security.yaml` or voters that name a context): use the new
  contexts. `yiggle.dynamic_form_wizard` is now `yiggle.hive.forms`; `_submissions`, `_submissions_export`,
  `_integrations`, `_payment` and `_processing` become `yiggle.hive.submissions`, `.submissions_export`,
  `.integrations`, `.payment` and `.processing`.
- Own admin code: calls to `/admin/api/fw/…` go to `/admin/api/hive/…`; a decorated list or form uses the new key
  (`hive_forms_list`, `hive_form_settings`, …), a host settings tab is served as `hive_form_<tab>`, and links built
  from an admin route name use `hive_*`. Form metadata that uses the bundle's Sulu field types writes `hive_*`
  (`hive_condition`, `hive_mail_text`, …, were `fw_*`).

Per-form permissions stored for the bundle's own form entity move to its new class name; those of a host's own form
entity stay as they are.


**Migrations.** The bundle's released migrations keep their namespace `Yiggle\FormWizardBundle\Migrations` for good,
so `doctrine_migration_versions` needs no change; new migrations use `Yiggle\Hive\Migrations`.

## 0.5 to 0.6: contexts

The commerce module is split into the contexts it was made of, and the mail and webhook contexts are one context
`Notification` ([ADR 031](docs/adr/031-contexts-after-the-commerce-split.md)). The `yiggle_hive.commerce` switch,
the configuration keys, service parameters, security contexts, translation keys, Stimulus identifiers, tables and
routes keep their names.

**PHP.** Rename the namespaces in your `use` statements; Rector's `hive-rename` set (see [Yiggle Hive](#05-to-06-yiggle-hive))
does it for every type a 0.5 host could use.
In `framework.messenger.routing`, the mail and webhook messages are now
`Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail` and
`Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook`: only swapping the `Yiggle\FormWizardBundle\`
prefix names a class that does not exist, and those messages are then sent during the request.

| 0.5 (`Yiggle\FormWizardBundle\…`) | 0.6 (`Yiggle\Hive\…`) |
|-------------------------------------|---------------------------|
| `Commerce\Infrastructure\Symfony\AsPaymentProvider`, `Commerce\Application\Payment\PaymentProviderInterface` | `Payment\Application\…` |
| `Commerce\Domain\Event\WizardPayment*Event` | `Payment\Domain\Event\Payment*Event` |
| `Commerce\Domain\Model\PaymentMode`, `PaymentSettings`, `PaymentStatus` | `Payment\Domain\Model\…` |
| `Commerce\Domain\Model\SubmissionPayment` | `Payment\Domain\Model\SubmissionPaymentInterface` |
| `Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface`, `SubmissionPaymentRepositoryInterface` | `Payment\Domain\Repository\…` |
| `Mail\Application\Message\SendStatusMail`, `Port\SubmissionMailerInterface`, `Type\LifecycleMailTypeProviderInterface` | `Notification\Application\Mail\…` |
| `Webhook\Application\Message\SendWebhook` | `Notification\Application\Webhook\Message\SendWebhook` |

The `@api` types that are new in 0.6 live here: orders, order lines, invoices, refunds and their events in
`Ordering` (`#[AsOrderLineSource]` in `Ordering\Application\OrderLine`), refunding providers in
`Payment\Application`, the order summary notices in `Pricing\Application\OrderSummary`, and the tax rate resolver,
seller tax profile, official rate source and VAT number check in `Tax`.


**Templates.** Move overrides in `templates/bundles/YiggleHiveBundle/` and
templates that include or extend these with `@YiggleHive/…`:

| 0.5 | 0.6 |
|-----|-----|
| `commerce/order_summary/_order_summary.html.twig` | `pricing/order_summary/_order_summary.html.twig` |
| `commerce/wizard/_receipt.html.twig`, `_receipt_mobile.html.twig` | `pricing/flow/…` |
| `commerce/streams/receipt/update.stream.html.twig` | `pricing/streams/receipt/update.stream.html.twig` |
| `commerce/wizard/_payment_result.html.twig` | `payment/flow/_payment_result.html.twig` |
| `commerce/payment/fake.html.twig`, `retry.html.twig` | `payment/…` |
| `commerce/invoice/invoice.html.twig` | `ordering/invoice/invoice.html.twig` |
| `mail/emails/wizard_mail.html.twig`, `wizard_mail.txt.twig` | `notification/mail/form_mail.html.twig`, `form_mail.txt.twig` |
| `mail/emails/_vat_label.html.twig` | `notification/mail/_vat_label.html.twig` |
| `submission/wizard/…` (every partial, `captcha/`, `variants/`) | `submission/flow/…` |
| `submission/wizard/FormWizard.html.twig` | `submission/flow/HiveForm.html.twig` |
| `submission/form/wizard_theme.html.twig` | `submission/form/form_theme.html.twig` |
| `submission/pages/wizard_page.html.twig` | `submission/pages/form_page.html.twig` |

An override left at the old path is ignored, without an error. Mail templates you registered under
`yiggle_hive.mail.templates` keep working; only an `extends` or `include` of the bundle's mail template needs the new
path.

**Sulu admin.** Rebuild the admin (`bin/adminconsole sulu:admin:update-build`); the admin package registers the same
fields and views from the new folders.

## 0.5 to 0.6: domain names

Types, Twig functions and makers are named in the domain language instead of after the form wizard
([ADR 032](docs/adr/032-names-in-the-domain-language.md)); the names outside PHP follow in
[website names](#05-to-06-website-names).

**PHP.** Rector's `hive-rename` set (see [Yiggle Hive](#05-to-06-yiggle-hive)) renames every type a 0.5 host could
use, and the property `wizard` of `SubmissionCompletedEvent`, `PaymentFailedEvent` and `CompleteSubmission`, which
is `form` now. Parameters named `$wizard`, `$wizardForm` or `$wizardId` in `@api` interfaces are `$form` and
`$formId`; rename them in calls with named arguments. The `Wizard` prefix is dropped, a few names say what the type
does. In `Yiggle\Hive\…`:

| 0.5 | 0.6 |
|-----|-----|
| `Form\Domain\Model\WizardFormInterface`, `WizardRenderVariant` | `Form\Domain\Model\FormInterface`, `RenderVariant` |
| `BaseWizardForm`, `WizardFormFactoryInterface`, `BaseWizardSubmission`, `WizardSubmissionFactoryInterface`, `Form\Infrastructure\Doctrine\WizardFormRepository`, `Submission\Infrastructure\Doctrine\WizardSubmissionRepository` | gone, see [final entities](#05-to-06-final-entities) |
| `Form\Domain\Repository\WizardFormRepositoryInterface` | `FormRepositoryInterface` |
| `Form\Domain\FieldType\WizardFieldTypeHandlerInterface`, `#[AsWizardFieldType]`, `AbstractWizardFieldTypeHandler` | `FieldTypeHandlerInterface`, `#[AsFieldType]`, `AbstractFieldTypeHandler` |
| `Form\Application\Validation\InvalidWizardDefinition` | `InvalidFormDefinition` |
| `Form\Application\Admin\WizardFormListColumnInterface` | `FormListColumnInterface` |
| `Submission\Domain\Model\WizardSubmissionInterface` | `SubmissionInterface` |
| `Submission\Domain\Repository\WizardSubmissionRepositoryInterface` | `SubmissionRepositoryInterface` |
| `Submission\Domain\Event\WizardSubmissionCreatedEvent`, `WizardSubmissionCompletedEvent` | `SubmissionCreatedEvent`, `SubmissionCompletedEvent` |
| `Submission\Application\Message\CompleteWizard` | `CompleteSubmission` |
| `Submission\Application\Provider\WizardFormProviderInterface` | `FormProviderInterface` |
| `Submission\UserInterface\Controller\Website\WizardContentController` | `FormContentController` |
| `Commerce\Domain\Event\WizardPaymentInitiatedEvent`, `WizardPaymentFailedEvent` | `Payment\Domain\Event\PaymentInitiatedEvent`, `PaymentFailedEvent` |

A Sulu page template that names the content controller (`<controller>`) or a `framework.messenger.routing` entry for
`CompleteWizard` must use the new name. `FormInterface` shares its
short name with Symfony's form interface: import one of them under an alias where a class needs both.

**Twig functions.** Rename them in your templates; an old name fails when the template is compiled:

| 0.5 | 0.6 |
|-----|-----|
| `form_wizard()` | `hive_form()` |
| `form_wizard_locale()`, `form_wizard_shows_receipt()` | `hive_form_locale()`, `hive_shows_receipt()` |
| `form_wizard_commerce_enabled()` | `hive_costs_money(form)`, see [money questions](#05-to-06-money-questions) |
| `form_wizard_order_notices()` | `hive_order_notices()` |
| `yw_class()`, `yw_width_class()`, `yw_heading()`, `yw_page_template()`, `yw_form_attributes()`, `yw_captcha()` | `hive_class()`, `hive_width_class()`, `hive_heading()`, `hive_page_template()`, `hive_form_attributes()`, `hive_captcha()` |

**Twig component.** `<twig:FormWizard id="…" />` is now `<twig:HiveForm id="…" />`; the old tag is not registered
any more. A copy of its template moves from `submission/wizard/FormWizard.html.twig` to
`submission/flow/HiveForm.html.twig`.

**Makers.** `make:wizard-field-type` and `make:wizard-payment-provider` are now `make:hive-field-type` and
`make:hive-payment-provider`, next to the new `make:hive-form-kind`, `make:hive-option-source` and
`make:hive-order-line-source`.

**Per-form permissions.** The migration moves Sulu's per-form permissions to the new form class name.

## 0.5 to 0.6: website names

Every name on the website says Hive or what it is now
([ADR 039](docs/adr/039-no-old-names-in-0-6.md)). None of the old names has an alias.

**Before you deploy.** Upgrade when no payment is open: a payment provider calls the webhook URL a payment was created
with, so a payment started before the upgrade is not confirmed afterwards; check it by hand in the provider's
dashboard. A pay-later link in a mail sent before the upgrade leads to a 404.

| What | 0.5 | 0.6 |
|------|-----|-----|
| Form URL and route | `/_wizard/{id}`, `fw_wizard` | `/_hive/form/{id}`, `hive_form` |
| Pay again | `/_wizard/pay/{submission}`, `fw_wizard_pay` | `/_hive/pay/{submission}`, `hive_pay` |
| Payment webhook | `POST /wizard/webhook/{provider}`, `fw_wizard_payment_webhook` | `POST /_hive/webhook/{provider}`, `hive_payment_webhook` |
| Receipt preview | `POST /_wizard/preview/{id}`, `fw_wizard_preview` | `POST /_hive/receipt-preview/{id}`, `hive_receipt_preview` |
| Test payment | `/_wizard/fake-payment/{reference}`, `fw_fake_payment` | `/_hive/fake-payment/{reference}`, `hive_fake_payment` |
| URL parameters | `fw_submission`, `fw_wizard_id`, `fw_sig` | `hive_submission`, `hive_form_id`, `hive_sig` |
| Webhook headers | `X-Form-Wizard-Signature`, `-Event`, `-Delivery`, `-Test` | `X-Hive-Signature`, `-Event`, `-Delivery`, `-Test` |
| Webhook user agent | `yiggle-form-wizard-webhook/1` | `yiggle-hive-webhook/1` |
| Form theme blocks | `wizard_flow`, `dynamic_wizard_step`, `wizard_navigator`, `wizard_content_block`, `wizard_file_upload`, `wizard_repeatable_group`, `wizard_repeatable_row` | `hive_flow`, `hive_step`, `hive_navigator`, `hive_content_block`, `hive_file_upload`, `hive_repeatable_group`, `hive_repeatable_row` |
| Theme helper blocks | `yw_width`, `yw_describedby`, `yw_condition_row_attributes` | `hive_width`, `hive_describedby`, `hive_condition_row_attributes` |
| Posted field names | `wizard_flow[…]`, `_wizard_id` | `hive_flow[…]`, `_hive_form_id` |
| Step form option | `wizard_step` | `step` |
| Template variables | `wizard`, `wizardId`, `wizard_views` (page) | `hiveForm`, `formId`, `hive_form_views` |
| CSS classes, data attributes, tokens | `yw-*`, `data-yw-*`, `--yw-*` | `hive-*`, `data-hive-*`, `--hive-*` |
| Element ids | `wizard-frame-{id}`, `wizard-receipt-*` | `hive-frame-{id}`, `hive-receipt-*` |
| Translation keys | `yiggle_hive.submission.wizard.*` | `yiggle_hive.submission.flow.*` |
| Sulu property types | `single_wizard_selection`, `wizard_selection` | `single_hive_form_selection`, `hive_form_selection` |
| Field type key | `wizard_repeatable_group` | `repeatable_group` (the migration rewrites stored fields) |
| Default upload directory | `var/form_wizard_uploads` | `var/hive_uploads` |
| Newsletter mail templates | `mail/form_wizard/newsletter.*.twig` | `mail/hive/newsletter.*.twig` |
| Admin list of forms | `#/form-wizard/forms` | `#/hive/forms` |

**Required.**

1. Template overrides and form themes: move them to the new paths (see [contexts](#05-to-06-contexts)) and rename
   blocks, variables, classes, ids and translation keys after the table. An override at an old path or an old block
   name is ignored without an error.
2. Sulu page templates: write `type="single_hive_form_selection"` for the property that selects a form. Stored page
   content keeps its value.
3. Your own stylesheet and scripts: rename `yw-` classes, `data-yw-` attributes, `--yw-` tokens and selectors on
   `wizard_flow[…]` names.
4. Uploads: if `uploads.directory` is not set, move `var/form_wizard_uploads` to `var/hive_uploads`, or set
   `yiggle_hive.uploads.directory: '%kernel.project_dir%/var/form_wizard_uploads'`. Until then the admin cannot open
   the files uploaded before.
5. Webhook receivers: check the signature in `X-Hive-Signature` and read `X-Hive-Event` and `X-Hive-Delivery`.
6. A rate limit or firewall rule on `/_wizard/…` covers `/_hive/…` now; a payment provider allowlist on
   `/wizard/webhook/…` covers `/_hive/webhook/…`.

## 0.5 to 0.6: money questions

The core no longer reads the commerce switch; it asks the money contexts
([ADR 033](docs/adr/033-money-questions-through-a-port-and-contributors.md)). Nothing changes for editors and
visitors.

- **Twig.** `hive_commerce_enabled()` is gone. Ask about the form instead: `hive_costs_money(form)` or
  `hive_shows_receipt(form)`.
- **Webhook payload.** Without payments, `submission.currency`, `submission.totalCents` and `receipt` are left out
  instead of `null`. A receiver that reads them should treat a missing key like `null`.
- **Webhook keys.** `WebhookSubmissionFieldsInterface::fields()` is now
  `WebhookPayloadContributorInterface::submissionFields()`, with `sections()` for top-level sections; both are `@api`
  (see [Webhook keys and export columns](docs/developer/extending/webhook-and-export-data.md)).
- **Admin JavaScript.** The config key `yiggle_hive` with `commerceEnabled` is gone. Mail and webhook fields read
  `yiggle_hive_notification` (`generalMailVariables`, `refundsAvailable`).

## 0.5 to 0.6: field types

A field type is built from parts ([ADR 034](docs/adr/034-field-type-parts.md),
[Field types](docs/developer/extending/field-types.md)). Every own field type adds
`implements Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface` for its `getSymfonyType()` and
`buildSymfonyOptions()`; one without it stops the container build with its name. If conditions on it should offer a
number, a date or its options instead of a text input, override `getValueKind()` (`FieldValueKind`): 0.5 guessed this
from the Symfony form type. Beyond that, field types that extend `AbstractFieldTypeHandler` change only where they used
a removed interface:

| 0.5 | 0.6 |
|-----|-----|
| `implements DisplayOnlyFieldTypeInterface` | `takesAnswers(): bool` returning `false` |
| `implements FieldTypePresentationInterface` | drop it; `getAdminIcon()` and `getAdminCategory()` are part of every handler (`AdminFieldTypeInterface`), with defaults in the base class |
| `AdminComplexityAwareInterface` | part of `FieldTypeDefinitionInterface` |
| `PriceAwareFieldTypeHandlerInterface::calculatePriceInCents()`, `ItemizedPriceFieldTypeHandlerInterface::priceItems()` | `Pricing\Domain\FieldType\FieldPriceInterface::priceItems()`; return one `PriceItem` for a single price |
| `ReceiptAwareFieldTypeHandlerInterface::getReceiptDescription()` | `FieldPriceInterface::receiptDescription()` |
| `ReceiptTriggeringFieldTypeHandlerInterface::shouldTriggerReceiptUpdate()` | `FieldPriceInterface::triggersReceiptUpdate()` |
| `Form\Domain\FieldType\PriceItem` | `Pricing\Domain\FieldType\PriceItem` |

A handler that implements `FieldTypeHandlerInterface` directly also adds `takesAnswers()`, `getValueKind()`,
`getFieldRoles()`, `getAdminIcon()` and `getAdminCategory()`.

The bundle asks a field type what it can instead of comparing its key. Implement `AnswerDisplayInterface`,
`EmailAnswerInterface`, `FileAnswerInterface`, `OptionSourceFieldTypeInterface` or `RowContainerFieldTypeInterface`
where your type should behave like the bundle's country or date, e-mail, upload, choice or repeatable group field, and
return its roles from `getFieldRoles()`. `FieldRole::forType()` and `FieldRole::fitsType()` are gone: ask the field
type's `getFieldRoles()`.

The settings screen no longer hides settings named `price` or `receiptLabel` by their name. Mark a setting only a
price needs with `AdminFieldTypeInterface::PART => CoreFieldType::PRICE_PART` in `getSuluProperties()`; it is then
left out where no `FieldPriceInterface` is registered for the field type, as before.

## 0.5 to 0.6: final entities

The bundle's entities are `final` and `@internal`
([ADR 030](docs/adr/030-target-architecture-before-1-0.md)); a host no longer replaces the form or submission
model. The `objects` configuration key, `BaseForm`, `BaseSubmission`, `FormFactoryInterface`,
`SubmissionFactoryInterface` and extending the Doctrine repositories are gone. Inject `FormRepositoryInterface` or
`SubmissionRepositoryInterface` to read them.

The bundle no longer maps `FormInterface` and `SubmissionInterface` to its entities with Doctrine's
`resolve_target_entities`. An entity of your own with an association to one of these interfaces, or DQL that selects
`FROM` them, stops working: store the form or submission uuid in a column instead and look it up through the
repository.

The bundle now needs `doctrine/orm` 3.4 and, on DoctrineBundle 2, version 2.19; it switches on
`enable_native_lazy_objects` there, as Doctrine loads final entities lazily only that way.

**Setters.** `SubmissionInterface` is for reading: `setForm()`, `setData()`, `setStatus()`, `setTotalAmountCents()`,
`setCurrency()`, `setReturnUrl()`, `setHandledAt()` and `setInternalNote()` are gone
([ADR 035](docs/adr/035-aggregates-guard-their-invariants.md)). Code that changed a submission belongs in the bundle
or in data of your own; tests that built submissions create them with `new Submission($form)` and the `@internal`
methods, at your own risk of change.

**Payment providers.** Type the attempt as `SubmissionPaymentInterface` in `startPayment()`, `refund()` and
`fetchRefundStatus()`, and store the provider's reference with `$payment->recordCheckout($reference, $checkoutUrl)`;
`setProviderReference()` and `setReturnUrl()` are gone. Orders, order lines, refunds and invoices reach hosts as
`OrderInterface`, `OrderLineInterface`, `RefundInterface` and `InvoiceInterface` (in events and repositories).

`FormInterface` is for reading in the same way: its setters (`setTitle()`, `setPublished()`, `setEnabled()`,
`setKind()`, …) are gone; the form editor and the settings sections change a form.

`FormInterface::isEnabled()` is gone and the migration drops the `enabled` column of `hive_forms`: the flag never had an
effect. Read `isPublished()` instead, and remove `enabled` from own queries on the table.

**A host model with own columns.** Move the extra data to an entity of your own that refers to the form or
submission by its uuid, and remove the `objects` configuration:

1. Create the entity, for example `App\Entity\FormCostCenter` with a `formUuid` column (unique) and the extra
   columns.
2. In a migration, create its table and copy the columns from `hive_forms` (or `hive_submission`):
   `INSERT INTO app_form_cost_center (form_uuid, cost_center) SELECT uuid, cost_center FROM hive_forms`, then drop
   the columns from the bundle table.
3. Read and write it where you used the subclass: a settings section's `read()` and `write()` get the form, so
   look up your entity by `$form->getUuid()` (see [Own data](docs/developer/extending/own-data.md)).

## 0.5 to 0.6: submissions keep their questions

The migration adds the table `hive_form_definitions` and the column `hive_submission.definition_hash`, and links every
existing submission to a definition rebuilt from its form as it is at the upgrade
([ADR 036](docs/adr/036-submissions-keep-what-they-answered.md)). Nothing else to do. Read the questions of a
submission with `SubmissionInterface::getDefinition()` instead of the live form; `isDefinitionReconstructed()` is true
for submissions placed before 0.6.

## 0.5 to 0.6: stylesheet

Only sites that load `assets/styles/form_wizard.css` are affected. Its rules now sit in the cascade layers
`yiggle.tokens`, `yiggle.base` and `yiggle.components` (ADR 020). CSS outside a layer always wins over CSS inside one,
whatever the specificity:

- The file is `hive.css`, its classes are `hive-*` and its tokens `--hive-*` (were `yw-*` and `--yw-*`, see
  [website names](#05-to-06-website-names)).
- A host rule that used to lose to a more specific bundle selector, for example a framework's `.btn` against
  `.hive-shell .hive-btn`, now wins. Check buttons, inputs and choice cards after the upgrade; add `theme.classes` or
  scope the framework rule if it should not apply inside the form.
- `!important` added only to beat the bundle can go.
- If your own CSS is in layers, declare the order before any stylesheet loads, with yours last:
  `@layer yiggle.tokens, yiggle.base, yiggle.components, site;`. A layer named earlier loses to one named later, so
  without this line your layers can lose to the bundle's.
- The default colours changed for contrast: the main button's text is dark (`--hive-on-primary: #0f172a`) instead of
  white, and `--hive-danger` is `#be123c` instead of `#e11d48`. Set the tokens to the old values to keep the old look.
- Optional: set `"fetch": "lazy"` for the bundle's controllers in `assets/controllers.json`, so pages without a form
  load none of its JavaScript.
- A copy of `_sidebar.html.twig` should add the `#hive-receipt-announcer` live region from the bundle's version, so
  screen readers hear the new total; without it the receipt still updates, silently.

## 0.5 to 0.6: form editor

**The visual form builder replaces Sulu's block editor.** The *Steps* tab opens the builder once you rebuild the Sulu
admin (`bin/adminconsole sulu:admin:update-build`). `bin/console yiggle:hive:check` reports an admin build without
the builder. The builder reads and saves the same `steps` value, so stored forms, submissions and the admin API do
not change and nothing needs migrating.

## 0.5 to 0.6: form settings

**The *Details* tab is now *Settings*.** The route (`/details`) and every property name stay the same, so stored
values and the admin API do not change. The sections are renamed and regrouped: `general`, `registering`,
`after_sending`, `privacy`, `advanced` and `webhooks` (*Connections*, last), see below (were `general`,
`display_settings`, `registration`, `webhooks`, `website`). The form key changed too; see *Settings sections in PHP* below. The translation keys
`yiggle_form_wizard.form.display_settings`, `.website_configuration` and `.registration` are removed.

**The *Settings* tab is drawn by Yiggle Hive** ([ADR 024](docs/adr/024-own-settings-screens.md)): the view
`.details` is now of type `yiggle_hive.settings_document` instead of a Sulu form view; route, payload and
toolbar actions stay. A host that overrides the `hive_form_settings` metadata or decorates Sulu's form view for this
tab loses that change; add a settings section in PHP instead. The same holds for the *Emails* tab (`.email`,
`hive_form_emails`) and the *Payment* tab (`/payment`, `hive_form_payment`). The translations
`yiggle_hive.commerce.payment.visitors`, `.pay`, `.do_not_pay`, `.amount` and `.provider` are now standalone labels
instead of parts of a sentence; a host that overrides them should reword its override. The shop settings
(`/shop-settings/details`) follow too; their VAT status uses the new label
`yiggle_hive.commerce.shop_settings.vat.charges`. So do the details of discount codes, series and series codes.

Errors of the general, registering, advanced and
connection settings now carry `property`.

**Adding a form asks only for the title.** The add view uses the new form key `hive_form_add`; after saving, the form
opens on *Steps & fields*. Fields a host added to the add view are now set on the *Settings* tab after saving.

**Tab order.** The form tabs get a `tabOrder`: *Steps & fields* 1024, *Settings* 2048, *Emails* 3072,
*Payment* 3584, *Submissions* 5120, *Insights* 6144. A host tab without an order sorts
first; give it one of the gaps to place it.

**Switches for optional settings.** The admin payload has five derived booleans: `limitRegistrations`,
`closeOnDate`, `redirectAfterSending`, `sendAdminMails` and `sendCustomerMails`. They are computed from the stored
values on read and never stored, so nothing needs migrating. A `PUT` without them is saved as before; with them, a
switch that is off clears its value (`maxRegistrations`, `openUntil`, `successLink`; `closedMessage` once both closing
switches are off) and the send switches win over `disableAdminMails` / `disableCustomerMails`, which stay in the payload.
The translation keys `yiggle_form_wizard.form.email.disable_admin` and `.disable_customer` are removed.

**Payment has its own tab.** The payment properties `paymentMode`, `paymentProvider`, `currency`, `fixedAmount`,
`showReceipt`, `discountCodesEnabled`, `paymentPendingTitle`, `paymentPendingText`, `paymentFailedTitle` and
`paymentFailedText` moved from the *Settings* tab to the new *Payment* tab (form key `hive_form_payment`, view
`yiggle_hive.form_edit.payment`). Property names and the admin payload stay the same.
The tab belongs to the payments module, so it does not exist with `commerce.enabled: false`. The translation keys
`yiggle_form_wizard.commerce.payment_mode` and
`yiggle_form_wizard.commerce.fixed_amount` are removed. The payment failed and payment reminder mails
(`commerce.payment_mails`, position 250) are on this tab too, after the payment texts, instead of on *Emails*.

**Webhooks are the *Connections* section of *Settings*.** The `webhooks` property stays on the *Settings* tab
(form key `hive_form_settings`) as its last section, `webhook.webhooks` at position 600, shown as one card per webhook
(admin field type `fw_webhooks`). The stored webhooks, the admin payload and the payload receivers
get do not change. The *Integrations* and *Webhook log* tabs are gone; the log shows per webhook on its card. The Sulu
resource and list `fw_webhook_attempts` / `fw_webhook_attempts_list`, the route `GET /admin/api/fw/forms/{id}/webhook-attempts`
and the translation keys `yiggle_form_wizard.webhook.attempts.*` and `yiggle_form_wizard.webhook.settings.{webhook,url,events,event_created,event_completed,secret,secret_info}`
are removed; use `GET /admin/api/hive/forms/{id}/webhook-deliveries` instead. Rebuild the admin
(`bin/adminconsole sulu:admin:update-build`).

**The *Email Settings* tab is now *Emails*.** Property names and the admin payload do not change; the form key is
`hive_form_emails` (was `fw_form_email`). Its sections are `mail.admin_mail` 100, `mail.customer_mail` 200,
`mail.sender` 300 and `mail.branding` 400; the payment mails moved to *Payment*. The translation keys
`yiggle_form_wizard.form.email.section_sender`, `section_branding` and `section_branding_info` are removed; the tab is
titled by `yiggle_hive.form.tabs.email`.

**Settings sections in PHP (BC break, no database change).** Every section on the *Settings*, *Emails* and *Payment*
tabs is now a `FormSettingsSectionInterface` service ([ADR 016](docs/adr/016-settings-sections-in-php.md),
[Own data](docs/developer/extending/own-data.md)). Stored values, property names and the admin payload do not change.

- The bundle no longer ships `config/forms/fw_form_details.xml`, `fw_form_email.xml` and `fw_form_payment.xml`. The
  tabs are served under the form keys `hive_form_settings`, `hive_form_emails` and `hive_form_payment`, and host XML
  with those keys is not read. Move each field of an override into a section:

  ```xml
  <!-- before: config/forms/fw_form_details.xml -->
  <section name="accounting">
      <meta><title>app.accounting</title></meta>
      <properties>
          <property name="costCenter" type="text_line" colspan="6">
              <meta><title>app.cost_center</title></meta>
          </property>
      </properties>
  </section>
  ```

  ```php
  // after: the build() method of your section
  public function build(SettingsSectionBuilder $section): void
  {
      $section->title('app.accounting');
      $section->text('costCenter', 'app.cost_center')->colspan(6);
  }
  ```

- `WizardFormAdminSectionInterface` (tag `yiggle_form_wizard.admin.form_section`) is removed. Keep `read()` and
  `write()` and add the rest of the section:

  ```php
  // before
  final readonly class CostCenterAdminSection implements WizardFormAdminSectionInterface
  {
      public function read(WizardFormInterface $form): array { /* ... */ }
      public function write(WizardFormInterface $form, array $payload): void { /* ... */ }
  }

  // after
  final readonly class CostCenterSection implements FormSettingsSectionInterface
  {
      public static function key(): string { return 'app.cost_center'; }
      public static function payloadKeys(): array { return ['costCenter']; }
      public function tab(): string { return FormSettingsTab::SETTINGS; }
      public function position(): int { return 950; }
      public function isAvailable(): bool { return true; }
      public function build(SettingsSectionBuilder $section): void { /* fields, see above */ }
      public function read(FormInterface $form): array { /* unchanged */ }
      public function write(FormInterface $form, array $payload): void { /* unchanged */ }
  }
  ```

- Two sections that claim the same payload key now fail the container build instead of overwriting each other.
- To change or drop a bundle section, decorate its service; a `FormMetadataVisitorInterface` that patched these
  tabs has nothing to patch any more.

**Admin lists and forms in PHP (BC break, no database change).** The bundle no longer ships `config/lists/` and
`config/forms/` and no longer adds them to `sulu_admin.lists.directories` / `sulu_admin.forms.directories`. Every
list (now `hive_forms_list`, `hive_submissions_list`, `hive_unconfirmed_submissions_list`, `hive_failed_messages_list`,
`hive_discount_codes_list`) and form (`hive_form_add`, `hive_form_steps`, `hive_discount_code_details`) is an
`AdminListInterface` or `AdminFormInterface` service ([ADR 016](docs/adr/016-settings-sections-in-php.md)). Columns,
filters and fields do not change, and host XML with one of these keys is not read.

- A host list XML that added a column, for example for a `FormListColumnInterface` value, becomes a decorator
  of the bundle's list:

  ```xml
  <!-- before: config/lists/fw_forms_list.xml -->
  <property name="costCenter" translation="app.cost_center" visibility="yes">
      <field-name>costCenter</field-name>
      <entity-name>%yiggle_form_wizard.model.form.class%</entity-name>
  </property>
  ```

  ```php
  // after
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

- `CommerceSubmissionListMetadataVisitor` is removed: the submissions list leaves out the total and the "awaiting
  payment" filter itself with `commerce.enabled: false`. A `ListMetadataVisitorInterface` or `FormMetadataVisitorInterface` of a
  host still runs on these lists and forms.

## 0.5 to 0.6: permissions per task

**New permissions, granted by a migration.** The *Yiggle Hive* group in *Settings > User roles* gets
`yiggle.hive.integrations` (view, edit), `yiggle.hive.payment` (view, edit), `yiggle.hive.shop_settings` (view, edit)
and `yiggle.hive.submissions_export` (view). Run `bin/console doctrine:migrations:migrate`: the bundle migration
`Version20261215120000` gives every role integrations, payment and shop settings with the view and edit it had on
forms, and export when it could view submissions, so no role loses access. Shop settings apply to every form: give
them only to roles that may change the bank account and VAT details. It only adds missing rows to Sulu's
`se_permissions` and does nothing without Sulu security. Narrow the roles afterwards where needed.

**What changes for roles without them.** Without integrations view the form payload no longer contains `webhooks`,
so the secret is not sent; without integrations or payment edit, a form `PUT` that changes those values answers `403`
(unchanged values pass). The webhook delivery, test message and secret rotation endpoints check the integrations
permission instead of the form permission, the discount code and refund endpoints the payment permission, the shop
settings endpoints the shop settings permission, and the submission export the export permission.

**Read-only payload key.** `GET /admin/api/hive/forms/{id}` returns `_readOnly`: the settings section keys, and `steps`
for the builder, the current user may not change. The admin disables those fields; the server ignores the key on
save. It also returns `_hidden`: the settings section keys the current user may not see; the admin leaves those
sections out. A host settings section guarded by its own permission implements `SecuredFormSettingsSectionInterface`.

## 0.5 to 0.6: PHP API

**Form admin API (backward compatible).** `GET /admin/api/hive/forms/{id}` returns `revision`, which goes up on every
save. A `PUT` that sends an older `revision` answers `409` with the reason in `detail` and changes nothing. A `PUT`
without `revision` is saved as before, so existing integrations keep working; send the `revision` you read to be
protected against overwriting someone else's changes.

**Public API.** 0.6 marks which types the backward compatibility promise covers once 1.0 is out
([ADR 005](docs/adr/005-public-api-boundary.md)):

- *Moved extension points.* Each extension point now has its interface, registration attribute and base class in one
  namespace. Rename them (the Rector set does):

  | 0.5 | 0.6 |
  |-----|-----|
  | `Form\Application\FieldType\AsWizardFieldType` | `Form\Domain\FieldType\AsFieldType` |
  | `Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler` | `Form\Domain\FieldType\AbstractFieldTypeHandler` |
  | `Commerce\Infrastructure\Symfony\AsPaymentProvider` | `Payment\Application\AsPaymentProvider` |

- *Now `@internal`.* Steps, fields, step fields (`Form\Domain\Model`), the mail settings with their status mails and
  branding, the availability settings and the completion messages are edited in the admin only. The
  `FormInterface` methods that return or take them (`getSteps()`, `getOrderedSteps()`, `addStep()`,
  `removeStep()`, `clearSteps()` and the getters and setters of the three settings) are `@internal` as well and may
  change in a minor release. Read a form's questions through Twig or the form admin API.
- *Use only.* `FormInterface`, `SubmissionInterface`, their repositories, the payment lookups,
  `FormProviderInterface`, `ConditionEvaluatorInterface` and `SubmissionMailerInterface` are for calling, not for
  implementing: decorate the services. A minor release may add methods to them.

**Step fields.** The builder moves step fields between steps with their uuid, so a step's step fields no longer use
orphan removal. Removing a step field from its step only detaches it; code that deletes step fields itself must also
remove them from the entity manager.

**One status.** *Published* and *Enabled* are one setting *Status*. The form payload has `status` (`draft` or
`online`), read from and written to `published`; `GET /admin/api/hive/forms/{id}` no longer returns `published` or
`enabled`, and a `PUT` no longer reads them: send `status`. The forms list column `enabled` is now `status`, so a host
list visitor or saved column setting for `enabled` needs updating. `FormInterface::isEnabled()` and `setEnabled()`
are removed and the migration drops the `enabled` column: `enabled` never had an effect, so use `isPublished()`.

**New forms start as a draft.** `POST /admin/api/hive/forms` creates a draft unless it sends `status: online`. Setting a form online while no step has a field is refused with a 422 on `status`; a save that
does not send a status keeps the current one, and existing forms in the database do not change. Forms created in
PHP with `new Form()` are still online by default.

**Sent-mail log.** A worker that dies while sending no longer leaves a confirmation that shows as sent but never went
out. `fw_sent_notifications` gets `claimed_at` (when sending started) and `sent_at` becomes nullable: it is set after
the mail went out. A claim that is still unsent after 15 minutes counts as *Unconfirmed* on the Processing dashboard
and is sent by the next retry. The organisation mail is logged on its own as `admin_notification` next to the
customer's `confirmation`, so a retry after a failed customer mail does not mail your organisation again; the
migration adds an `admin_notification` entry for every logged confirmation. Reports that read the table directly
should count only rows with a `sent_at`. The queue now sends the two mails one by one through an internal
service; `SubmissionMailerInterface::sendSubmissionMails()` still sends both and stays
`@api`, but decorating it no longer affects the queued mails.

**Orders (Commerce).** A submission with a price now places an order whose lines keep what the customer
saw, so a later price change or a deleted option no longer changes receipts, mails, exports or webhook payloads.
`OrderRepositoryInterface` (use only), `OrderPlacedEvent`, `OrderPaidEvent` and `Money` are new `@api` types. Choice
fields with several priced options selected now show one receipt line per option instead of one line with the
labels joined; the total is unchanged. A custom price field can offer the same with
`ItemizedPriceFieldTypeHandlerInterface`.

**Refunds (Commerce).** `RefundingPaymentProviderInterface`, `ProviderRefund`, `RefundInterface` and `RefundStatus` are new
`@api` types; a custom provider implements the interface to offer refunds from the admin. `OrderState` has two new
cases, `PartiallyRefunded` and `Refunded`: a `match` over it needs them. `OrderRefundedEvent` is now dispatched for
every refund, also a partial one, and has a third property `refund`; a listener that assumed a full refund checks
`$event->order->getState() === OrderState::Refunded`.

**Tax categories (Commerce).** A price field's tax settings are `taxCategory`, holding a category (`standard`,
`reduced`, `reduced_2`, `zero`, `exempt`) instead of the 0.5 `vatRate` with a Dutch percentage, and `pricesExcludeTax`
instead of `pricesExcludeVat`. The migration converts every stored form; the old keys and percentages are no longer
read, so code or form imports that write field configuration use the new keys. The rate follows
from the seller's country and the order date (ADR 021). `Form\Domain\Vat\VatRate` is removed (it was `@internal`);
the VAT breakdown of a receipt holds a `TaxDecision` under `rate`. Templates that override the receipt or the mails and
used `vat.rate.value` now use `vat.rate.percentage` and `vat.rate.exempt`. Webhook payloads keep `rate` (`"21"`,
`"exempt"`) and add `category`, `jurisdiction` and `scheme` to each `vat` row. `TaxRegimeInterface`
with `#[AsTaxRegime]`, `TaxTransaction`, `TaxLine`, `TaxQuote`, `CheckedTaxId`, `CustomerTaxProfile` with `TaxAddress` and
`TaxIdCheck`, `SalesRegion`, the field roles (`FieldRole`), `SellerTaxProfileInterface`, `TaxCategory`,
`TaxDecision`, `TaxJurisdiction` and `TaxScheme` are new `@api` types: tax rules of your own are a regime for the
seller's country, which decides a whole sale at once (ADR 029). A seller profile of your own implements
`getJurisdiction()`, `chargesTax()` and `registrations()` (a decision holds its rate in parts per million and a jurisdiction, ADR 029), and
`OrderLineInterface::getTaxDecision()` reads what an order line stores; see
[Tax rates and decisions](docs/developer/extending/tax.md).

**Tax names in templates (Commerce).** Overridden templates that show tax read the regime's name: the translation keys
`yiggle_hive.form.receipt.vat_rate`, `vat_exempt` and `yiggle_hive.form.order_summary.vat_rate_country` are now
`tax_rate`, `tax_exempt` and `tax_rate_country` and take `%name%` (`('yiggle_hive.tax.name.' ~ vat.rate.taxName)|trans`);
`yiggle_hive.form.receipt.subtotal` takes `%name%` from `yiggle_hive.tax.in_sentence.<name>`. The invoice template's
`chargesVat`, `seller.vatNumber` and `customer.vatNumber` are `chargesTax`, `seller.taxNumber` and `customer.taxId`; it
also gets `taxName`, `taxNameInSentence` and `taxNumberLabel`, which replace `yiggle_hive.commerce.invoice.vat` and
`vat_number`. `InvoiceInterface::getSeller()` and `getCustomer()` return those keys, and each tax row of an invoice
holds `name`. Stored invoices are migrated.

**Amounts in minor units (Commerce).** An amount is stored in the minor unit of its currency (cents for the euro,
yen for the yen, fils for the Kuwaiti dinar). `FieldPriceInterface::priceItems()` and `receiptDescription()` take the
form's `Shared\Domain\Money\Currency` as their last argument; turn a decimal price into minor units with
`$currency->toMinor()`. Overridden templates format amounts with `amount|hive_money(currency, locale)` instead of
`(amount / 100)|format_currency(currency, {}, locale)`, which shows a yen or dinar amount wrong.
Every `@api` name, payload key and template variable that ended in `Cents` ends in `Minor`: `Money::$minor`,
`OrderLineInterface::getGrossMinor()`, `getNetMinor()`, `getTaxMinor()`, `getUnitPriceMinor()`,
`getDiscountShareMinor()`, `InvoiceInterface::getTotalMinor()` and the `grossMinor`, `netMinor`, `taxMinor` and
`unitPriceMinor` keys of its lines and tax rows, `RefundInterface::getAmountMinor()`,
`SubmissionPaymentInterface::getAmountMinor()`, `SubmissionInterface::getTotalAmountMinor()`, `PriceItem::$unitMinor`
and `totalMinor()`, `SourceLine::$unitMinor`, `SourceOption::$unitMinor`, `TaxLine::$amountMinor`; webhook receivers
read `amountMinor`, `totalMinor`, `subtotalMinor`, `netMinor` and `vatMinor`. Stored invoices and refunds are migrated.

**Removing submissions.** `SubmissionRepositoryInterface::remove()` only registers the removal, like the
form and discount code repositories (ADR 003); call `EntityManagerInterface::flush()` after it. The submission's
uploaded files are deleted after that flush, so code that removes a submission no longer deletes its files itself.

**Setting errors.** `InvalidFormDefinition` takes an optional `property` (last argument) and has
`InvalidFormDefinition::forSetting($property, $translationKey)` for a form setting that needs a change; the 422
response then returns the translated message and `property`.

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
