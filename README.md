<h1>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/brand/png/hive-lockup-reversed-256.png">
    <img src="docs/brand/png/hive-lockup-256.png" alt="Yiggle Hive" width="238">
  </picture>
</h1>

[![CI](https://github.com/Predjee/form-wizard-bundle/actions/workflows/ci.yml/badge.svg)](https://github.com/Predjee/form-wizard-bundle/actions)
[![Latest Version](https://img.shields.io/packagist/v/yiggle/hive-bundle.svg)](https://packagist.org/packages/yiggle/hive-bundle)
[![Downloads](https://img.shields.io/packagist/dt/yiggle/hive-bundle.svg)](https://packagist.org/packages/yiggle/hive-bundle)
[![License](https://img.shields.io/github/license/Predjee/form-wizard-bundle.svg)](https://github.com/Predjee/form-wizard-bundle/blob/main/LICENSE)

Multi-step forms for **Sulu 3**. Editors build them in a visual form builder in the Sulu admin: add steps and
fields, drag them into place and say when a field or step shows, without touching code. The website renders them
with Symfony Forms. Submissions, mails and webhooks are handled in the background, so the bundle runs on shared
hosting. Payments are optional and experimental until 0.7 (`commerce.enabled`): a form without prices is a plain
form.

![Adding a field and a visibility rule in the form builder](https://raw.githubusercontent.com/Predjee/form-wizard-bundle/main/docs/images/form-builder.gif)

The bundle follows [semantic versioning](https://semver.org): build on the types marked `@api`; everything marked
`@internal` may change in any release
([ADR 005](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/adr/005-public-api-boundary.md)). Types also
marked `@experimental` (prices, payments, discount codes, VAT, orders until 0.7) may change in any release too
([ADR 038](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/adr/038-release-based-contracts.md)). Breaking
changes only come in a major release and are listed in
[UPGRADE](https://github.com/Predjee/form-wizard-bundle/blob/main/UPGRADE.md).

## Features

- **Visual form builder:** steps as tabs, a searchable field list, settings next to the field, drag to reorder, a
  problems overview before saving and a preview as visitors see it.
- **Fields:** text, choices, dates, file uploads, consent, content blocks, hidden values and repeatable groups.
- **Conditions:** show fields and steps based on earlier answers, built as a sentence, checked again on the server.
- **Mails:** to the site and the customer, with variables, rules per receiver, branding and a test mail.
- **Submissions:** list, detail with history, CSV/Excel export, retention per form and personal data requests.
- **Places and closing dates:** a maximum number of places and a date after which the form closes.
- **Webhooks:** signed deliveries with retries and a log per attempt.
- **Operating:** processing dashboard, failed message retry and a `yiggle:hive:check` setup check.
- **Spam protection:** honeypot, timing and rate limits out of the box, Cloudflare Turnstile optional.
- **No frontend build:** Stimulus controllers via AssetMapper, an optional stylesheet, or your own CSS classes.
- **Extensible:** own field types, payment providers, completion gates, mail templates and event listeners.
- **Money for forms (optional, experimental until 0.7):** prices, VAT, discount codes, invoices and refunds,
  Mollie built in, retry and reminder mails. Off unless `commerce.enabled` is set; its types may change in any release.

A form has one language; for a multilingual site, create one form per language
([ADR 001](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/adr/001-one-language-per-form.md)).

## Compatibility

| Component    | Supported       | Tested in CI                         |
|--------------|-----------------|--------------------------------------|
| PHP          | 8.4+            | 8.4, 8.5                             |
| Symfony      | 7.4 / 8.x       | 7.4 (lowest and newest), 8           |
| Sulu         | 3.x             | 3.0 (lowest) and newest              |
| Doctrine ORM | 3.x (DBAL 4.5+) | lowest and newest                    |
| Database     | MySQL 8.0+, MariaDB 10.11+ | MySQL 8.0, MariaDB 10.11  |

## Quick start

Starting from a new `sulu/skeleton`? Run `composer require symfony/asset-mapper symfony/doctrine-messenger` first and
load `{{ importmap('app') }}` in your base template; the
[installation guide](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/user/installation.md#starting-from-the-sulu-skeleton)
explains why.

1. Install the bundle, add its routes and Stimulus controllers, and set the sender in `.env.local`
   (`YIGGLE_HIVE_DEFAULT_FROM_EMAIL`; without Flex, register `Yiggle\Hive\YiggleHiveBundle` in `config/bundles.php`):

   ```bash
   composer require yiggle/hive-bundle
   bin/console yiggle:hive:install
   ```

2. Create the tables:

   ```bash
   bin/console doctrine:migrations:migrate
   ```

3. Add `"@yiggle/hive-bundle": "file:../../vendor/yiggle/hive-bundle/assets/admin/"` to the
   dependencies in `assets/admin/package.json`, `import '@yiggle/hive-bundle';` to `assets/admin/app.js`, and
   rebuild the admin:

   ```bash
   bin/adminconsole sulu:admin:update-build
   ```

4. Check that `assets/app.js` imports `./stimulus_bootstrap.js`, so the controllers step 1 registered load.
5. Route `ProcessSubmission`, `SendStatusMail` and `SendWebhook` to an async Messenger transport and run
   `messenger:consume` (Supervisor, systemd or cron).
6. Check the setup; every problem comes with its fix:

   ```bash
   bin/console yiggle:hive:check
   ```

7. Grant the *Yiggle Hive* permissions to a role, add a form under *Yiggle Hive > Forms*, build its
   steps on *Steps & fields* and set its *Status* to *Online* on *Settings*.
8. Add a form block to your page templates ([how](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/user/installation.md#place-a-form-on-a-page)) and select the form on a page.

The [installation guide](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/user/installation.md) has every
step in full, including the cron lines for shared hosting.

## Documentation

| Guide | For |
|-------|-----|
| [User guide](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/user/README.md) | Installing, configuring, building forms, submissions and operating |
| [Developer guide](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/developer/README.md) | Your first extension in fifteen minutes, every extension point, reference and testing |
| [Architecture decisions](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/adr/README.md) | Why the bundle is built the way it is |
| [UPGRADE](https://github.com/Predjee/form-wizard-bundle/blob/main/UPGRADE.md) | Steps for every release |
| [CHANGELOG](https://github.com/Predjee/form-wizard-bundle/blob/main/CHANGELOG.md) | What changed in every release |

## Contributing

```bash
composer install
composer qa
```

`composer qa` runs ECS, the dependency analyser, Rector, Deptrac, PHPStan, PHPUnit and the JavaScript tests. How the tests are set up is in
[Contributing](https://github.com/Predjee/form-wizard-bundle/blob/main/CONTRIBUTING.md#how-the-bundle-tests-itself).

## License

MIT, see [LICENSE](https://github.com/Predjee/form-wizard-bundle/blob/main/LICENSE).
