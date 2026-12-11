# Testing your extension

> **Who is this for:** developers writing tests for code that extends the bundle.
> **What you will know:** what to test with plain unit tests, what to check against the booted container, and how the bundle's own test kernels are set up.

The bundle ships no test helpers: its `tests/` folder is `autoload-dev` and not installed with the package. Your
extension works with `@api` types and plain services, so PHPUnit stubs of the `@api` interfaces and Symfony's own
test tools cover it.

## Field types

A handler has no dependencies on a request or the database; test it directly. `make:hive-field-type` writes a
test like this next to the handler:

```php
// tests/HiveForm/RatingFieldTypeHandlerTest.php
<?php

declare(strict_types=1);

namespace App\Tests\HiveForm;

use App\HiveForm\RatingFieldTypeHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\NotBlank;

final class RatingFieldTypeHandlerTest extends TestCase
{
    public function testRequiredFieldIsNotBlank(): void
    {
        $constraints = (new RatingFieldTypeHandler())->getConstraints(['required' => true]);

        self::assertNotEmpty(array_filter($constraints, static fn (object $c): bool => $c instanceof NotBlank));
    }

    public function testOffersOneChoicePerStar(): void
    {
        $options = (new RatingFieldTypeHandler())->buildSymfonyOptions(['max' => '3']);

        self::assertSame(['1' => 1, '2' => 2, '3' => 3], $options['choices']);
    }

    public function testIgnoresAnUnusableMaximum(): void
    {
        $options = (new RatingFieldTypeHandler())->buildSymfonyOptions(['max' => 'many']);

        self::assertCount(5, $options['choices']);
    }
}
```

Test the config you do not expect too: `$config` is whatever an editor saved.

## Event listeners

Events are plain objects with public constructors. Stub the form and submission interfaces:

```php
// tests/EventListener/PushToCrmTest.php
<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\EventListener\PushToCrm;
use App\Message\SyncSubmissionToCrm;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

final class PushToCrmTest extends TestCase
{
    public function testDispatchesTheSubmissionUuid(): void
    {
        $submission = self::createStub(SubmissionInterface::class);
        $submission->method('getUuid')->willReturn('0193f5c2-0000-7000-8000-000000000001');

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(static fn (SyncSubmissionToCrm $m): bool => $m->submissionUuid === '0193f5c2-0000-7000-8000-000000000001'))
            ->willReturnCallback(static fn (object $m): Envelope => new Envelope($m));

        (new PushToCrm($bus))(new SubmissionCompletedEvent(self::createStub(FormInterface::class), $submission));
    }
}
```

The same works for admin sections, list columns, completion gates, lifecycle mail providers and personal-data
sections: each takes `@api` interfaces you can stub.

## Payment providers

Test the status mapping and the request you send with Symfony's `MockHttpClient`, so no test calls the provider:

```php
$client = new MockHttpClient(new MockResponse('{"status":"paid"}'), 'https://api.acme.test');
$provider = new AcmePayProvider($client, $urlGenerator, $returnUrls);

self::assertSame(PaymentStatus::Completed, $provider->fetchStatus('tr_123'));
```

For the whole flow (redirect, webhook, return page), enable the fake provider in the test or dev environment, see
[Configuration](../user/configuration.md#testing-payments-locally).

## Wiring

These commands fail when an extension is not registered or two claim the same key. Run them in CI:

```bash
bin/console lint:container
bin/console debug:hive
bin/console yiggle:hive:check
```

`debug:hive` lists every field type and payment provider by key; a missing one means the class is not
autoconfigured. A duplicate key already fails `lint:container`.

## How the bundle tests itself

Contributors run the suites with `composer qa`, or one part: `composer test`, `composer test-js`, `composer analyse`,
`composer deptrac`. The PHP suites boot small kernels from `tests/Kernel/`:

| Kernel | Boots |
|--------|-------|
| `MinimalTestKernel` | Framework, Doctrine (SQLite) and the bundle with the money contexts; Sulu stays off (`YIGGLE_FW_DISABLE_SULU=1` in `phpunit.xml.dist`). Host extensions (a field type, a settings section, a form kind, an option source, an order line source) come from `tests/Fixtures/Extension/`. |
| `CommerceDisabledTestKernel` | The same with `commerce.enabled: false`, to prove the core works alone. |
| `UnderscoreNamingTestKernel` | Doctrine's underscore naming strategy, as many hosts use. |
| `PlainSymfonyTestKernel` | A fresh `symfony/skeleton`: no Sulu bundles and no bundle-specific migrations configuration. |
| `MySqlTestKernel` | The minimal kernel on the database of `FW_TEST_MYSQL_URL`, for the upgrade and concurrency tests. |
| `CaptchaTestKernel`, `RateLimitTestKernel`, `StatelessCsrfTestKernel`, `PreviewPageTestKernel`, `SearchTestKernel` | One setting each: a captcha provider, a tight rate limit, Symfony's stateless CSRF token, the preview inside a webspace page template, Sulu's admin search on SEAL's memory adapter. |

`tests/Integration/IntegrationTestCase.php` and `tests/Functional/FunctionalTestCase.php` boot `MinimalTestKernel`
and create the schema from the mapping for every test. `tests/Support/` holds in-memory repositories and recording
buses for unit tests. `tests/js/` tests the browser's condition rules and the admin's mail variables with
`node --test`, and `js_budget.test.mjs` keeps the website controllers lazy and within 15 kB gzip together
([ADR 020](../adr/020-frontend-contract.md) rule 8); the condition cases in `tests/Fixtures/condition-cases.json` run against the PHP evaluator too
([ADR 011](../adr/011-one-condition-evaluator.md)).

`tests/Unit/Shared/PublicApiTest.php` keeps the `@api` boundary: it fails when an `@api` type exposes an
`@internal` one, and when a page under `docs/developer/extending/`, `reference.md` or `testing.md` names an
`@internal` type ([ADR 005](../adr/005-public-api-boundary.md)).
`tests/Unit/Shared/DocNamesTest.php` fails when README or a page under `docs/user/` or `docs/developer/` names a
bundle type or method that does not exist, so the docs follow the code ([ADR 038](../adr/038-release-based-contracts.md)).

### On MySQL or MariaDB

SQLite does not honour row locks, so the tests that need a real database run only when `FW_TEST_MYSQL_URL` names one
whose name ends in `_test` (every table in it is dropped):

- the migration and upgrade tests (`MySqlMigrationTest`, `UpgradedDatabaseFunctionalTest`);
- the concurrency tests (`*MySqlTest` under `tests/Integration/`): two PHP processes, each with its own connection,
  start at the same moment and take the last place of a form, claim the same payment or hold the same discount code.
  Exactly one may win; each test fails when the row lock or the conditional update behind it is removed.
  `MySqlTestKernel` makes MySQL report matched rows, so only the update's condition can refuse the second claim.

```bash
docker run -d --rm --name fw-mysql -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=fw_bundle_test -p 3306:3306 mysql:8.0
FW_TEST_MYSQL_URL='mysql://root:root@127.0.0.1:3306/fw_bundle_test?serverVersion=8.0.32&charset=utf8mb4' \
  vendor/bin/phpunit --filter 'MySql|UpgradedDatabaseFunctionalTest'
```

For MariaDB use `mariadb:10.11` and `serverVersion=10.11.0-MariaDB`. CI runs `composer test` on MySQL 8.0 and this
filter again on MariaDB 10.11.

### In a browser

`tests/Browser/` holds Playwright smoke tests: a visitor completes a two-step form inside its Turbo frame and sees the
success view, and an editor adds a field in the admin builder and saves it. The visitor's page runs under
`script-src 'self' 'nonce-…'; style-src 'self'` and fails on any CSP violation; axe checks each step, the error summary
and the success view and fails on a serious or critical WCAG 2.2 AA issue ([ADR 020](../adr/020-frontend-contract.md)
rules 4 and 6). The host page is standalone, so the skeleton's layout does not count against the bundle. They run against a Sulu project with the
bundle installed, its admin built and the default `admin`/`admin` user (`bin/adminconsole sulu:build dev`):

```bash
# in the Sulu project: a host page that embeds a form with hive_form()
cp -R /path/to/form-wizard-bundle/tests/Browser/host/. . && bin/console cache:clear
symfony serve --port=8000   # or: bin/console asset-map:compile && php -S 127.0.0.1:8000 -t public

# in the bundle
cd tests/Browser && npm install && npx playwright install chromium
FW_BROWSER_BASE_URL=http://127.0.0.1:8000 npx playwright test
```

`FW_BROWSER_ADMIN_USER` and `FW_BROWSER_ADMIN_PASSWORD` override the admin login. The tests create their own forms;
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
[the installation guide](../user/installation.md) step by step, builds the admin and runs
`tests/FreshInstall/FreshInstallSmokeTest.php` inside the skeleton, then the browser tests above.
The job runs nightly and on pull requests that touch the installation; before a release, start it by hand
(*Actions → Fresh install → Run workflow*). A step that has to differ from the guide is a docs bug: fix the guide.

### Backward compatibility

`composer bc-check` compares the `@api` surface of the last commit (`HEAD`, not uncommitted changes) with the newest `v0.5.*` tag (or the tag you pass:
`sh tools/bc-check/check.sh v0.5.0`) using `roave/backward-compatibility-check`. The tool is installed on its own in
`tools/bc-check/`, so its dependencies never meet the bundle's, and it skips `@internal` types. CI runs it on every
push. Before 1.0 a reported break gets no adapter or deprecation
([ADR 030](../adr/030-target-architecture-before-1-0.md)): it needs a section in `UPGRADE.md` with the reason and the
maintainer's approval, and only then a matching `<ignored-regex>` in `.roave-backward-compatibility-check.xml` that
names its UPGRADE section. From 1.0 on a break waits for the next major release. Admin API and webhook payloads,
templates and Stimulus controllers are outside what the tool sees: compare them with the tag by hand before a release.

A method added to a `@use-only` interface is not a break ([ADR 005](../adr/005-public-api-boundary.md)): the
baseline holds one `was added to interface` regex per such interface, anchored on its name, so removed and changed
methods are still reported. `PublicApiTest` fails when that list and the `@use-only` tags disagree.
