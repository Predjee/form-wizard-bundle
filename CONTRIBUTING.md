# Contributing

> **Who is this for:** anyone sending a change to this bundle.
> **What you will know:** how to set up, which checks must pass and how a change is shaped.

## Setup

- PHP 8.4 (production target; do not use PHP 8.5-only syntax even if you run 8.5 locally)
- Composer 2
- Node.js, only for the JavaScript tests

```bash
composer install
composer qa
```

`composer qa` runs ECS, composer-dependency-analyser, Rector (dry run), deptrac, PHPStan, PHPUnit and the Node tests. Every
one must be green. Run a single one with `composer cs`, `deps`, `rector-check`, `deptrac`, `analyse`, `test` or `test-js`;
`composer cs-fix` fixes coding standard issues.

Two checks are not part of `composer qa`:

- `composer smoke-no-dev` boots the bundle without dev packages. Run it after changing autoloading, service wiring or
  optional dependencies.
- The migration test needs MySQL. Point `HIVE_TEST_MYSQL_URL` at an empty database
  (`mysql://root:root@127.0.0.1:3306/hive_migration_test?serverVersion=8.0.32&charset=utf8mb4`); without it the
  test is skipped locally. CI always runs it.

## How a change is shaped

- **Architecture.** Code lives in a bounded context under `src/<Context>/{Domain,Application,Infrastructure,UserInterface}`.
  `deptrac.php` holds the rules; read [`docs/developer/architecture.md`](docs/developer/architecture.md) and the
  [ADRs](docs/adr/README.md) before moving code between contexts or layers. A change that breaks an ADR needs a new ADR.
- **Public API.** Every type is marked `@api` or `@internal` ([ADR 005](docs/adr/005-public-api-boundary.md)). Changing
  an `@api` signature is a BC break: list it in `CHANGELOG.md` and `UPGRADE.md`.
- **Database.** Schema changes ship as a new migration in `migrations/`. Never edit a released migration.
- **Language.** Everything in the repository is English. User-facing text goes into `translations/*.en.yaml` and
  `translations/*.nl.yaml`, always both.
- **Tests.** Unit tests for logic, a functional test for HTTP flows. Condition logic exists in PHP and JavaScript: change
  both and add a case to `tests/Fixtures/condition-cases.json`.
- **Docs.** Update the page that describes the behaviour, following [`docs/CONVENTIONS.md`](docs/CONVENTIONS.md), and add a
  `CHANGELOG.md` line.

## Versioning

From 1.0 the bundle follows [semantic versioning](https://semver.org).

- **Patch** (1.0.x): bug fixes only.
- **Minor** (1.x.0): new features and deprecations. An `@api` type, method, configuration option, route or
  translation key keeps working; a deprecation triggers a notice and names its replacement.
- **Major** (x.0.0): removes what was deprecated and may break the `@api` surface. Every break is listed in
  `UPGRADE.md`.
- `@internal` types may change in any release ([ADR 005](docs/adr/005-public-api-boundary.md)).
- A new migration may ship in a minor release, but never one that loses data; released migrations are never
  edited.

`composer bc-check` compares the `@api` surface with the latest release and runs in CI; outside a major release it
must pass.

## Commits

One commit per ticket, English [Conventional Commits](https://www.conventionalcommits.org) with the ticket as scope:

```text
feat(YH-123): short summary in the imperative
```

Types: `feat`, `fix`, `refactor`, `test`, `docs`, `ci`, `chore`. A ticket split into parts uses a letter suffix
(`YH-123a`). Without a ticket, leave the scope out or name the context (`fix(Mail): ...`).

## How the bundle tests itself

Contributors run the suites with `composer qa`, or one part: `composer test`, `composer test-js`, `composer analyse`,
`composer deptrac`. The PHP suites boot small kernels from `tests/Kernel/`:

| Kernel | Boots |
|--------|-------|
| `MinimalTestKernel` | Framework, Doctrine (SQLite) and the bundle with the money contexts; Sulu stays off (`enable_sulu: false`). Host extensions (a field type, a settings section, a form kind, an option source, an order line source) come from `tests/Fixtures/Extension/`. |
| `CommerceDisabledTestKernel` | The same with `commerce.enabled: false`, to prove the core works alone. |
| `UnderscoreNamingTestKernel` | Doctrine's underscore naming strategy, as many hosts use. |
| `PlainSymfonyTestKernel` | A fresh `symfony/skeleton`: no Sulu bundles and no bundle-specific migrations configuration. |
| `MySqlTestKernel` | The minimal kernel on the database of `HIVE_TEST_MYSQL_URL`, for the upgrade and concurrency tests. |
| `CaptchaTestKernel`, `RateLimitTestKernel`, `StatelessCsrfTestKernel`, `PreviewPageTestKernel`, `SearchTestKernel` | One setting each: a captcha provider, a tight rate limit, Symfony's stateless CSRF token, the preview inside a webspace page template, Sulu's admin search on SEAL's memory adapter. |

`tests/Integration/IntegrationTestCase.php` and `tests/Functional/FunctionalTestCase.php` boot `MinimalTestKernel`
and create the schema from the mapping for every test. `tests/Support/` holds in-memory repositories and recording
buses for unit tests. `tests/js/` tests the browser's condition rules and the admin's mail variables with
`node --test`, and `js_budget.test.mjs` keeps the website controllers lazy and within 15 kB gzip together
([ADR 020](docs/adr/020-frontend-contract.md) rule 8); the condition cases in `tests/Fixtures/condition-cases.json` run against the PHP evaluator too
([ADR 011](docs/adr/011-one-condition-evaluator.md)).

`tests/Unit/Shared/PublicApiTest.php` keeps the `@api` boundary: it fails when an `@api` type exposes an
`@internal` one, and when a page under `docs/developer/extending/`, `reference.md` or `testing.md` names an
`@internal` type ([ADR 005](docs/adr/005-public-api-boundary.md)).
Translations are checked at three levels. `tests/Unit/Shared/TranslationKeysTest.php` fails on a key written out in
the code that English or Dutch lacks, and on a translation nothing uses. In the test kernels the translator is wrapped
by `tests/Support/Translation/StrictTranslator`: a functional or integration test fails when anything it renders asks
for a `yiggle_hive.` key that the requested locale does not define itself, so a fallback to English counts too. The
failure lists `locale domain: key`; add the key to both `translations/*.en.yaml` and `*.nl.yaml`.
`tests/Integration/Shared/RuntimeTranslationKeysTest.php` covers keys put together from a prefix and a value: a new
place that builds a key fails until its values (an enum, a list of constants) are listed there.
`AdminMetadataParityTest`, `SettingsFormMetadataParityTest` and `FieldTypeMetadataTranslationsTest` build the admin
lists, forms, settings tabs and every field type's settings in both locales; `TranslatedEverywhereFunctionalTest`
renders a form with every core field type and all its mails in both. The admin JavaScript has its own check,
`tests/js/admin_translations.test.mjs`: every key passed to `translate()` or to a prefixing helper
(`const t = (key) => translate(\`yiggle_hive.form.builder.${key}\`)`) must exist in `admin.en.yaml` and `admin.nl.yaml`,
and a key built from a value (`` t(`kind_${kind}`) ``) is listed in its `BUILT` map with every value it can take, read
from the constant, enum or function that gives the value.

`tests/Unit/Shared/DocNamesTest.php` fails when README or a page under `docs/user/` or `docs/developer/` names a
bundle type or method that does not exist, so the docs follow the code ([ADR 038](docs/adr/038-release-based-contracts.md)).

### On MySQL or MariaDB

SQLite does not honour row locks, so the tests that need a real database run only when `HIVE_TEST_MYSQL_URL` names one
whose name ends in `_test` (every table in it is dropped):

- the migration and upgrade tests (`MySqlMigrationTest`, `UpgradedDatabaseFunctionalTest`);
- the concurrency tests (`*MySqlTest` under `tests/Integration/`): two PHP processes, each with its own connection,
  start at the same moment and take the last place of a form, claim the same payment or hold the same discount code.
  Exactly one may win; each test fails when the row lock or the conditional update behind it is removed.
  `MySqlTestKernel` makes MySQL report matched rows, so only the update's condition can refuse the second claim.

```bash
docker run -d --rm --name hive-mysql -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=hive_test -p 3306:3306 mysql:8.0
HIVE_TEST_MYSQL_URL='mysql://root:root@127.0.0.1:3306/hive_test?serverVersion=8.0.32&charset=utf8mb4' \
  vendor/bin/phpunit --filter 'MySql|UpgradedDatabaseFunctionalTest'
```

For MariaDB use `mariadb:10.11` and `serverVersion=10.11.0-MariaDB`. CI runs `composer test` on MySQL 8.0 and this
filter again on MariaDB 10.11.

### In a browser

`tests/Browser/` holds Playwright smoke tests: a visitor completes a two-step form inside its Turbo frame and sees the
success view, and an editor adds a field in the admin builder and saves it. The visitor's page runs under
`script-src 'self' 'nonce-…'; style-src 'self'` and fails on any CSP violation; axe checks each step, the error summary
and the success view and fails on a serious or critical WCAG 2.2 AA issue ([ADR 020](docs/adr/020-frontend-contract.md)
rules 4 and 6). The host page is standalone, so the skeleton's layout does not count against the bundle. They run against a Sulu project with the
bundle installed, its admin built and the default `admin`/`admin` user (`bin/adminconsole sulu:build dev`):

```bash
# in the Sulu project: a host page that embeds a form with hive_form()
cp -R /path/to/form-wizard-bundle/tests/Browser/host/. . && bin/console cache:clear
symfony serve --port=8000   # or: bin/console asset-map:compile && php -S 127.0.0.1:8000 -t public

# in the bundle
cd tests/Browser && npm install && npx playwright install chromium
HIVE_BROWSER_BASE_URL=http://127.0.0.1:8000 npx playwright test
```

`HIVE_BROWSER_ADMIN_USER` and `HIVE_BROWSER_ADMIN_PASSWORD` override the admin login. The tests create their own forms;
remove the host page from the project afterwards. CI runs them at the end of the fresh-install job.

`consequence_dialog.spec.mjs` needs no Sulu project. It serves the admin's `ConsequenceDialog` on a fixture page,
with React from its UMD build, and goes through it with the keyboard only: focus stays inside, Escape cancels and
gives focus back, and pressing Enter twice confirms once. Run it alone with `npx playwright test consequence_dialog`.

`shop_settings.spec.mjs` goes through the *Shop settings* screen with the keyboard only: it opens the VAT section,
adds a rate from a date and removes it again through the confirmation dialog, so it leaves no rate behind. It needs
Commerce enabled in the project and is skipped when the seller's country has no rates.

`tests/Browser/zap-baseline.sh <base-url> <form-id> <submission-uuid>` runs an OWASP ZAP baseline (passive) scan
against the same project, with Docker and jq, and fails on a medium or high alert. The fresh-install job runs it
nightly after the browser tests; reports land in `zap-report/`.

### Fresh install

`.github/workflows/fresh-install.yml` installs the bundle the way a site builder does: it creates a `sulu/skeleton`,
requires the bundle from a `git archive` of the checkout (so `export-ignore` applies as on Packagist), follows
[the installation guide](docs/user/installation.md) step by step, builds the admin and runs
`tests/FreshInstall/FreshInstallSmokeTest.php` inside the skeleton, then the browser tests above.
The job runs nightly and on pull requests that touch the installation; before a release, start it by hand
(*Actions → Fresh install → Run workflow*). A step that has to differ from the guide is a docs bug: fix the guide.

### Backward compatibility

`composer bc-check` compares the `@api` surface of the last commit (`HEAD`, not uncommitted changes) with the newest release tag, release candidates left out (or the tag you pass:
`sh tools/bc-check/check.sh v0.5.0`) using `roave/backward-compatibility-check`. The tool is installed on its own in
`tools/bc-check/`, so its dependencies never meet the bundle's, and it skips `@internal` types. CI runs it on every
push. Before 1.0 a reported break gets no adapter or deprecation
([ADR 030](docs/adr/030-target-architecture-before-1-0.md)): it needs a section in `UPGRADE.md` with the reason and the
maintainer's approval, and only then a matching `<ignored-regex>` in `.roave-backward-compatibility-check.xml` that
names its UPGRADE section. From 1.0 on a break waits for the next major release. Admin API and webhook payloads,
templates and Stimulus controllers are outside what the tool sees: compare them with the tag by hand before a release.

A method added to a `@use-only` interface is not a break ([ADR 005](docs/adr/005-public-api-boundary.md)): the
baseline holds one `was added to interface` regex per such interface, anchored on its name, so removed and changed
methods are still reported. `PublicApiTest` fails when that list and the `@use-only` tags disagree.
