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

Then load the importmap in the `<head>` of your base template:

```twig
{# templates/base.html.twig #}
{% block importmap %}{{ importmap('app') }}{% endblock %}
```

The form needs no inline scripts or styles, so it runs under a strict Content Security Policy
(`script-src 'self'; style-src 'self'`). The importmap itself is an inline script: give it a nonce, for example
`importmap('app', { nonce: csp_nonce('script') })` with NelmioSecurityBundle, which also adds it to `script-src`.

The skeleton's `.env` also sets `APP_ENV=prod`; set `APP_ENV=dev` in `.env.local` while you build locally.

## 1. Install the bundle

```bash
composer require yiggle/form-wizard-bundle
```

The Flex recipe enables the bundle and adds:

- `config/packages/yiggle_form_wizard.yaml` with the sender and the Mollie keys read from environment variables;
- the website routes (`/_wizard/…`) and the admin routes;
- `YIGGLE_FORM_WIZARD_DEFAULT_FROM_EMAIL`, `YIGGLE_FORM_WIZARD_DEFAULT_FROM_NAME`,
  `YIGGLE_FORM_WIZARD_MOLLIE_API_KEY` and `YIGGLE_FORM_WIZARD_MOLLIE_WEBHOOK_URL_BASE` in `.env`.

Without Flex, or when Composer reports *From auto-generated recipe* for the bundle (it then only enabled the bundle),
copy the `config/` files from
[`docs/recipe/0.5/`](https://github.com/Predjee/form-wizard-bundle/tree/main/docs/recipe/0.5) in the bundle's repository
(the Composer package does not contain `docs/`), add the variables to `.env.local` and, without Flex, register
`Yiggle\FormWizardBundle\YiggleFormWizardBundle::class => ['all' => true]` in `config/bundles.php`.

Composer also installs `symfony/stimulus-bundle` and `symfony/ux-turbo`. Check that `assets/app.js` imports
`./stimulus_bootstrap.js`; the Stimulus recipe adds it only when `assets/app.js` already exists.

## 2. Create the tables

The bundle owns its tables (`fw_*`), ships the migrations for them and registers them with DoctrineMigrationsBundle
itself, so there is no migrations path to configure.

```bash
bin/console doctrine:migrations:migrate
```

On a fresh database the baseline migration creates the tables. On an existing install it sees `fw_forms`, skips itself,
and only the missing upgrade migrations run.

Never generate migrations for the bundle tables in your project. Once the bundle migrations ran,
`doctrine:migrations:diff` contains no `fw_*` changes; if it does, delete that migration and report it. Why the bundle
works this way: [ADR 012](../adr/012-bundle-owned-migrations.md).

## 3. Add the admin to the Sulu build

Add the bundle's admin code as a package of the Sulu admin build:

```json
// assets/admin/package.json
{
    "dependencies": {
        "@yiggle/form-wizard-bundle": "file:../../vendor/yiggle/form-wizard-bundle/assets/admin/"
    }
}
```

```javascript
// assets/admin/app.js
import '@yiggle/form-wizard-bundle';
```

Then rebuild the admin:

```bash
bin/adminconsole sulu:admin:update-build
```

Answer `n` when the build asks to overwrite `webpack.config.js` and `package.json`. Rebuild after every bundle update;
run `npm install` in `assets/admin` first so the copy in `node_modules` is refreshed. If you commit the build
(`public/build/admin`), production needs no Node.js.

## 4. Enable the website controllers

The wizard uses Stimulus controllers for conditional fields, live validation, the receipt and repeatable groups. With
`symfony/stimulus-bundle` and AssetMapper they need no build step. Symfony Flex adds them to `assets/controllers.json`
on install; without Flex, add them yourself:

```json
{
    "controllers": {
        "@yiggle/form-wizard-bundle": {
            "condition": { "enabled": true, "fetch": "lazy" },
            "field-validation": { "enabled": true, "fetch": "lazy" },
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

The optional stylesheet gives the wizard a neutral look to build on. The bundle maps it for AssetMapper; link it in
your base template:

```twig
{# templates/base.html.twig #}
<link rel="stylesheet" href="{{ asset('yiggle/form-wizard-bundle/form_wizard.css') }}">
```

To use the classes of your own CSS framework instead, see [Look of the wizard](configuration.md#look-of-the-wizard).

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
            'Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission': async
            'Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail': async
            'Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook': async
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
17 * * * *  cd /path/to/project && bin/console yiggle:form-wizard:purge-uploads --older-than=24 --quiet
17 3 * * *  cd /path/to/project && bin/console yiggle:form-wizard:purge --quiet
```

| Command | How often | Why |
|---------|-----------|-----|
| `messenger:consume async` | Always running, or every minute | Sends mails, webhooks and payment reminders. |
| `yiggle:form-wizard:purge-uploads` | Hourly | Deletes files of forms that were never finished. |
| `yiggle:form-wizard:purge` | Daily | Deletes submissions past their retention period, see [Submissions](submissions.md#retention-and-purging). |

With `symfony/scheduler` installed, the bundle schedules the nightly purge itself (03:17). Consume its transport
instead of the third cron line:

```cron
* * * * *   cd /path/to/project && bin/console messenger:consume scheduler_yiggle_form_wizard --time-limit=55 --quiet
```

## 7. Check the setup

```bash
bin/console yiggle:form-wizard:check
```

The command checks the migrations, the Messenger routing, the admin build, the upload directory, the mailer and the
payment configuration, and gives the fix for every problem it finds. It exits non-zero on errors, so you can run it
after every deploy.

## 8. Give editors access and build a first form

1. In *Settings > User roles*, grant the *Form Wizard* permissions (see [Operating](operating.md#before-you-go-live)).
2. Open *Yiggle Form Wizard > Forms*, add a form, give it one step and one field on *Steps & fields*,
   and set its *Status* to *Online* on *Settings*.
3. Add the form wizard block to a page and select the form.

Forms show up in Sulu's admin search by title and open their edit view. To find forms that existed before the bundle
was installed or updated, index them once with `bin/adminconsole cmsig:seal:reindex --index=admin`.

[Building forms](building-forms.md) covers everything a form can do.

### Outside Sulu content

To place a form in any Twig template, for example on the page of your own controller:

```twig
{{ form_wizard('0193f5c2-…') }}

{# or, with symfony/ux-twig-component #}
<twig:FormWizard id="0193f5c2-…" class="my-wizard" />
```

The form posts to `/_wizard/{id}` inside its Turbo frame, so the page needs no code for it. After finishing, the
visitor returns to the page the form is on.
