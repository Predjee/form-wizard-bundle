# Yiggle Form Wizard Bundle

[![CI](https://github.com/Predjee/form-wizard-bundle/actions/workflows/ci.yml/badge.svg)](https://github.com/Predjee/form-wizard-bundle/actions)
[![Latest Version](https://img.shields.io/packagist/v/yiggle/form-wizard-bundle.svg)](https://packagist.org/packages/yiggle/form-wizard-bundle)
[![Downloads](https://img.shields.io/packagist/dt/yiggle/form-wizard-bundle.svg)](https://packagist.org/packages/yiggle/form-wizard-bundle)
[![License](https://img.shields.io/github/license/Predjee/form-wizard-bundle.svg)](https://github.com/Predjee/form-wizard-bundle/blob/main/LICENSE)

Multi-step forms for **Sulu 3**. Editors build them in a visual form builder in the Sulu admin: add steps and
fields, drag them into place and say when a field or step shows, without touching code. The website renders them
with Symfony Forms. Submissions, mails and webhooks are handled in the background, so the bundle runs on shared
hosting. Payments are optional: a form without prices is a plain form.

![Adding a field and a visibility rule in the form builder](https://raw.githubusercontent.com/Predjee/form-wizard-bundle/main/docs/images/form-builder.gif)

The bundle follows [semantic versioning](https://semver.org): build on the types marked `@api`; everything marked
`@internal` may change in any release
([ADR 005](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/adr/005-public-api-boundary.md)). Breaking
changes only come in a major release and are listed in
[UPGRADE](https://github.com/Predjee/form-wizard-bundle/blob/main/UPGRADE.md).

## Features

- **Visual form builder:** steps as tabs, a searchable field list, settings next to the field, drag to reorder, a
  problems overview before saving and a preview as visitors see it.
- **Fields:** text, choices, dates, file uploads, consent, content blocks, hidden values and repeatable groups.
- **Conditions:** show fields and steps based on earlier answers, built as a sentence, checked again on the server.
- **Mails:** to the site and the customer, with variables, rules per receiver, branding and a test mail.
- **Submissions:** list, detail with history, CSV/Excel export, retention per form and personal data requests.
- **Payments (optional):** prices, VAT, discount codes, capacity and closing dates, Mollie built in, retry and
  reminder mails.
- **Webhooks:** signed deliveries with retries and a log per attempt.
- **Operating:** processing dashboard, failed message retry and a `yiggle:form-wizard:check` setup check.
- **Spam protection:** honeypot, timing and rate limits out of the box, Cloudflare Turnstile optional.
- **No frontend build:** Stimulus controllers via AssetMapper, an optional stylesheet, or your own CSS classes.
- **Extensible:** own field types, payment providers, completion gates, mail templates and event listeners.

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

1. Install the bundle; the Flex recipe adds the configuration and routes:

   ```bash
   composer require yiggle/form-wizard-bundle
   ```

2. Create the tables:

   ```bash
   bin/console doctrine:migrations:migrate
   ```

3. Add `"@yiggle/form-wizard-bundle": "file:../../vendor/yiggle/form-wizard-bundle/assets/admin/"` to the
   dependencies in `assets/admin/package.json`, `import '@yiggle/form-wizard-bundle';` to `assets/admin/app.js`, and
   rebuild the admin:

   ```bash
   bin/adminconsole sulu:admin:update-build
   ```

4. Check that Flex added the bundle's Stimulus controllers to `assets/controllers.json`.
5. Route `ProcessSubmission`, `SendStatusMail` and `SendWebhook` to an async Messenger transport and run
   `messenger:consume` (Supervisor, systemd or cron).
6. Check the setup; every problem comes with its fix:

   ```bash
   bin/console yiggle:form-wizard:check
   ```

7. Grant the *Form Wizard* permissions to a role, add a form under *Yiggle Form Wizard > Forms*, build its
   steps on *Steps & fields* and set its *Status* to *Online* on *Settings*.
8. Add the form wizard block to a page and select the form.

The [installation guide](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/user/installation.md) has every
step in full, including the cron lines for shared hosting.

## Documentation

| Guide | For |
|-------|-----|
| [User guide](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/user/README.md) | Installing, configuring, building forms, submissions and operating |
| [Developer guide](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/developer/README.md) | Architecture, extension points, reference and testing |
| [Architecture decisions](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/adr/README.md) | Why the bundle is built the way it is |
| [UPGRADE](https://github.com/Predjee/form-wizard-bundle/blob/main/UPGRADE.md) | Steps for every release |
| [CHANGELOG](https://github.com/Predjee/form-wizard-bundle/blob/main/CHANGELOG.md) | What changed in every release |

## Contributing

```bash
composer install
composer qa
```

`composer qa` runs ECS, the dependency analyser, Rector, Deptrac, PHPStan, PHPUnit and the JavaScript tests. How the tests are set up is in
[Testing](https://github.com/Predjee/form-wizard-bundle/blob/main/docs/developer/testing.md).

## License

MIT, see [LICENSE](https://github.com/Predjee/form-wizard-bundle/blob/main/LICENSE).
