# Installation

> **Who is this for:** site builders adding the bundle to a Sulu 3 project.
> **What you will know:** how to go from `composer require` to a working first form, including the Messenger worker and scheduled commands.

## Requirements

| Component | Version |
|-----------|---------|
| PHP | 8.4+ (the `zip` extension enables Excel exports) |
| Symfony | 7.4 / 8.x |
| Sulu | 3.x |
| Doctrine ORM | 3.x (DBAL 4.5+) |

You also need a working Symfony Mailer DSN and a Messenger transport. The Doctrine transport is enough; no Redis or
RabbitMQ is needed, so the bundle runs on shared hosting.

### Starting from the Sulu skeleton

A new `sulu/skeleton` project has no AssetMapper and no Doctrine Messenger transport, and its base template loads no
JavaScript. Install both first, so the Stimulus and Turbo recipes the bundle pulls in can register their packages:

```bash
composer require symfony/asset-mapper symfony/doctrine-messenger
```

The AssetMapper recipe loads the importmap in your base template; check that this line is there (in the `<head>` or
before `</body>`) and add it only when it is missing, as Twig refuses a second block of the same name:

```twig
{# templates/base.html.twig #}
{% block importmap %}{{ importmap('app') }}{% endblock %}
```

AssetMapper maps the whole `assets/` directory, and in a Sulu project that holds the admin build with its
`node_modules`. Leave it out, or `bin/console asset-map:compile` stops at the first Sulu admin file:

```yaml
# config/packages/asset_mapper.yaml
framework:
    asset_mapper:
        paths:
            - assets/
        excluded_patterns:
            - '*/assets/admin/*'
```

The form needs no inline scripts or styles, so it runs under a strict Content Security Policy
(`script-src 'self'; style-src 'self'`). The importmap itself is an inline script: give it a nonce, for example
`importmap('app', { nonce: csp_nonce('script') })` with NelmioSecurityBundle, which also adds it to `script-src`.
Turbo adds one small `<style>` for its progress bar and reads its nonce from `<meta name="csp-nonce" content="…">`;
give it the style nonce of your policy (`csp_nonce('style')` with NelmioSecurityBundle). Load your own CSS with a
`<link>` rather than `import './styles/app.css'` in `assets/app.js`: AssetMapper turns a CSS import into a `data:`
script, which such a policy blocks, and with it every controller of the page.

The skeleton's `.env` also sets `APP_ENV=prod`; set `APP_ENV=dev` in `.env.local` while you build locally.

## 1. Install the bundle

```bash
composer require yiggle/hive-bundle
```

Symfony Flex registers the bundle in `config/bundles.php`; without Flex, add
`Yiggle\Hive\YiggleHiveBundle::class => ['all' => true]` yourself. The bundle has no Flex recipe: one command adds
the website routes (`/_hive/…`), the admin routes and the Stimulus controllers:

```bash
bin/console yiggle:hive:install
```

It writes `config/routes/yiggle_hive.yaml` unless your routes already import the bundle's, registers the controllers
in `assets/controllers.json` (see [step 4](#4-enable-the-website-controllers)) and never overwrites what is there, so
running it again is safe.

No configuration file is needed. Set the sender, and the Mollie key when you take payments, in `.env.local`:

```dotenv
YIGGLE_HIVE_DEFAULT_FROM_EMAIL=forms@example.com
YIGGLE_HIVE_DEFAULT_FROM_NAME="My Organisation"
YIGGLE_HIVE_MOLLIE_API_KEY=test_…
# Only when Mollie cannot reach this site's own URL, for example a tunnel to localhost.
YIGGLE_HIVE_MOLLIE_WEBHOOK_URL_BASE=
```

Everything else has a working default; [Configuration](configuration.md) lists the options, which take precedence
over these variables when you set them in `config/packages/yiggle_hive.yaml`.

Composer also installs `symfony/stimulus-bundle` and `symfony/ux-turbo`. Check that `assets/app.js` imports
`./stimulus_bootstrap.js`; the Stimulus recipe adds it only when `assets/app.js` already exists.

## 2. Create the tables

The bundle owns its tables (`hive_*`), ships the migrations for them and registers them with DoctrineMigrationsBundle
itself, so there is no migrations path to configure.

```bash
bin/console doctrine:migrations:migrate
```

On a fresh database the baseline migration creates the tables. On an existing install it sees `fw_forms`, skips itself,
and only the missing upgrade migrations run.

Never generate migrations for the bundle tables in your project. Once the bundle migrations ran,
`doctrine:migrations:diff` contains no `hive_*` changes; if it does, delete that migration and report it. Why the bundle
works this way: [ADR 012](../adr/012-bundle-owned-migrations.md).

## 3. Add the admin to the Sulu build

Add the bundle's admin code as a package of the Sulu admin build:

```json
// assets/admin/package.json
{
    "dependencies": {
        "@yiggle/hive-bundle": "file:../../vendor/yiggle/hive-bundle/assets/admin/"
    }
}
```

```javascript
// assets/admin/app.js
import '@yiggle/hive-bundle';
```

Then rebuild the admin:

```bash
bin/adminconsole sulu:admin:update-build
```

Answer `n` when the build asks to overwrite `webpack.config.js` and `package.json`. Rebuild after every bundle update;
remove the copy in `node_modules` first (`rm -rf node_modules/@yiggle && npm install` in `assets/admin`): npm
keeps a copied `file:` package without a version, so `npm install` alone leaves the old admin in place. If you commit the build
(`public/build/admin`), production needs no Node.js.

## 4. Enable the website controllers

The form uses Stimulus controllers for conditional fields, live validation, the receipt and repeatable groups. With
`symfony/stimulus-bundle` and AssetMapper they need no build step. `bin/console yiggle:hive:install` (step 1) adds
them to `assets/controllers.json`, keeping any setting you changed; the result looks like this:

```json
{
    "controllers": {
        "@yiggle/hive-bundle": {
            "condition": { "enabled": true, "fetch": "lazy" },
            "field-validation": { "enabled": true, "fetch": "lazy" },
            "frame-exit": { "enabled": true, "fetch": "lazy" },
            "receipt-trigger": { "enabled": true, "fetch": "lazy" },
            "repeatable": { "enabled": true, "fetch": "lazy" },
            "step-focus": { "enabled": true, "fetch": "lazy" },
            "captcha": { "enabled": true, "fetch": "lazy" }
        }
    },
    "entrypoints": []
}
```

`lazy` loads a controller only on pages that show a form, so the rest of your site loads none of the bundle's
JavaScript.

The optional stylesheet gives the form a neutral look to build on. The bundle maps it for AssetMapper; link it in
your base template:

```twig
{# templates/base.html.twig #}
<link rel="stylesheet" href="{{ asset('yiggle/hive-bundle/hive.css') }}">
```

To use the classes of your own CSS framework instead, see [Look of the form](configuration.md#look-of-the-form).

## 5. Route the background messages

Mails, webhooks and the processing after a submission run in the background. Route the bundle's messages to an
asynchronous transport:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        failure_transport: failed
        transports:
            async: '%env(MESSENGER_TRANSPORT_DSN)%'
            failed: 'doctrine://default?queue_name=failed'
        routing:
            'Yiggle\Hive\Submission\Application\Message\ProcessSubmission': async
            'Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail': async
            'Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook': async
            'Yiggle\Hive\Ordering\Application\Invoice\Message\IssueMissedInvoices': async  # with payments
```

Without this routing everything is handled during the request: a slow mail server or webhook receiver then slows down
the visitor's last step, and payment reminders cannot be delayed. Why: [ADR 010](../adr/010-asynchronous-submission-processing.md).

With the Doctrine transport, create its table once, also on production; the Sulu skeleton sets `auto_setup=0` in
`MESSENGER_TRANSPORT_DSN`, so Messenger does not create it on its own:

```bash
bin/console messenger:setup-transports
```

## 6. Run the worker and the scheduled commands

A worker has to consume the `async` transport. On a server with Supervisor or systemd, keep it running:

```bash
bin/console messenger:consume async --time-limit=3600
```

On shared hosting, start it from cron every minute; the time limit stops it before the next one starts:

```cron
* * * * *   cd /path/to/project && bin/console messenger:consume async --time-limit=55 --quiet
17 * * * *  cd /path/to/project && bin/console yiggle:hive:purge-uploads --older-than=24 --quiet
17 3 * * *  cd /path/to/project && bin/console yiggle:hive:purge --quiet
```

| Command | How often | Why |
|---------|-----------|-----|
| `messenger:consume async` | Always running, or every minute | Sends mails, webhooks and payment reminders. |
| `yiggle:hive:purge-uploads` | Hourly | Deletes files of forms that were never finished. |
| `yiggle:hive:purge` | Daily | Deletes submissions past their retention period, see [Submissions](submissions.md#retention-and-purging). |
| `yiggle:hive:tax-rates:check` | Weekly, only with `commerce.tax_rate_check.enabled` | Compares your VAT rates with the official rates, see [Shop settings](shop-settings.md#checking-against-the-official-rates). |

With `symfony/scheduler` installed, the bundle schedules the hourly upload purge (at minute 17), the nightly purge
(03:17) and, when switched on, the weekly rate check (Monday 04:41) itself. It keeps their last runs in the app cache,
so a worker that was not running at that time catches up once when it starts. Consume its transport instead of the
second and third cron line:

```cron
* * * * *   cd /path/to/project && bin/console messenger:consume scheduler_yiggle_hive --time-limit=55 --quiet
```

## 7. Check the setup

```bash
bin/console yiggle:hive:check
```

The command checks the migrations, the Messenger routing, the admin build, the upload directory, the mailer and the
payment configuration, and gives the fix for every problem it finds. It exits non-zero on errors, so you can run it
after every deploy.

## 8. Give editors access and build a first form

1. In *Settings > User roles*, grant the *Yiggle Hive* permissions (see [Operating](operating.md#before-you-go-live)).
2. Open *Yiggle Hive > Forms*, add a form, give it one step and one field on *Steps & fields*,
   and set its *Status* to *Online* on *Settings*.
3. Add a form block to a page and select the form (see [Place a form on a page](#place-a-form-on-a-page)).

Forms show up in Sulu's admin search by title and open their edit view. To find forms that existed before the bundle
was installed or updated, index them once with `bin/adminconsole cmsig:seal:reindex --index=admin`.

[Building forms](building-forms.md) covers everything a form can do.

### Place a form on a page

The bundle ships the field type `single_hive_form_selection`, not a block: add it to a block or page template of your
own, so the form sits in your layout. For example `config/templates/blocks/form.xml`:

```xml
<?xml version="1.0" ?>
<template xmlns="http://schemas.sulu.io/template/template"
          xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
          xsi:schemaLocation="http://schemas.sulu.io/template/template http://schemas.sulu.io/template/template-1.0.xsd">
    <key>form</key>
    <meta>
        <title lang="en">Form</title>
    </meta>
    <properties>
        <property name="form" type="single_hive_form_selection">
            <meta>
                <title lang="en">Form</title>
            </meta>
        </property>
    </properties>
</template>
```

Add the block to the `blocks` property of your page templates and render it in its Twig template; `block.form` is
the selected form, or empty when the editor chose none:

```twig
{% if block.form %}
    {{ hive_form(block.form.uuid) }}
{% endif %}
```

Selecting a form records the page as a place where it is used: deleting the form shows that page first, and
clicking the selected form opens it in the admin.

### Outside Sulu content

To place a form in any Twig template, for example on the page of your own controller:

```twig
{{ hive_form('0193f5c2-…') }}

{# or, with symfony/ux-twig-component #}
<twig:HiveForm id="0193f5c2-…" class="my-form" />
```

The form posts to `/_hive/form/{id}` inside its Turbo frame, so the page needs no code for it. After finishing, the
visitor returns to the page the form is on.
