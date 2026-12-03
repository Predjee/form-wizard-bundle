# Testing your extension

> **Who is this for:** developers writing tests for code that extends the bundle.
> **What you will know:** what to test with plain unit tests, what to check against the booted container, and how the bundle's own test kernels are set up.

The bundle ships no test helpers: its `tests/` folder is `autoload-dev` and not installed with the package. Your
extension works with `@api` types and plain services, so PHPUnit stubs of the `@api` interfaces and Symfony's own
test tools cover it.

## Field types

A handler has no dependencies on a request or the database; test it directly. `make:wizard-field-type` writes a
test like this next to the handler:

```php
// tests/FormWizard/RatingFieldTypeHandlerTest.php
<?php

declare(strict_types=1);

namespace App\Tests\FormWizard;

use App\FormWizard\RatingFieldTypeHandler;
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
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Event\WizardSubmissionCompletedEvent;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

final class PushToCrmTest extends TestCase
{
    public function testDispatchesTheSubmissionUuid(): void
    {
        $submission = self::createStub(WizardSubmissionInterface::class);
        $submission->method('getUuid')->willReturn('0193f5c2-0000-7000-8000-000000000001');

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(static fn (SyncSubmissionToCrm $m): bool => $m->submissionUuid === '0193f5c2-0000-7000-8000-000000000001'))
            ->willReturnCallback(static fn (object $m): Envelope => new Envelope($m));

        (new PushToCrm($bus))(new WizardSubmissionCompletedEvent(self::createStub(WizardFormInterface::class), $submission));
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
bin/console debug:form-wizard
bin/console yiggle:form-wizard:check
```

`debug:form-wizard` lists every field type and payment provider by key; a missing one means the class is not
autoconfigured. A duplicate key already fails `lint:container`.

## How the bundle tests itself

Contributors run the suites with `composer qa`, or one part: `composer test`, `composer test-js`, `composer analyse`,
`composer deptrac`. The PHP suites boot small kernels from `tests/Kernel/`:

| Kernel | Boots |
|--------|-------|
| `MinimalTestKernel` | Framework, Doctrine (SQLite) and the bundle with Commerce; Sulu stays off (`YIGGLE_FW_DISABLE_SULU=1` in `phpunit.xml.dist`). |
| `CommerceDisabledTestKernel` | The same with `commerce.enabled: false`, to prove the core works alone. |
| `ExtendedModelTestKernel` | A host with replaced form and submission entities and an own admin section (fixtures in `tests/Fixtures/Extension/`). |
| `UnderscoreNamingTestKernel` | Doctrine's underscore naming strategy, as many hosts use. |

`tests/Integration/IntegrationTestCase.php` and `tests/Functional/FunctionalTestCase.php` boot `MinimalTestKernel`
and create the schema from the mapping for every test. `tests/Support/` holds in-memory repositories and recording
buses for unit tests. `tests/js/` tests the browser's condition rules and the admin's mail variables with
`node --test`; the condition cases in `tests/Fixtures/condition-cases.json` run against the PHP evaluator too
([ADR 011](../adr/011-one-condition-evaluator.md)).

`tests/Unit/Shared/PublicApiTest.php` keeps the `@api` boundary: it fails when an `@api` type exposes an
`@internal` one, and when a page under `docs/developer/extending/`, `reference.md` or `testing.md` names an
`@internal` type ([ADR 005](../adr/005-public-api-boundary.md)).

`.github/workflows/fresh-install.yml` installs the bundle the way a site builder does: it creates a `sulu/skeleton`,
requires the bundle from a `git archive` of the checkout (so `export-ignore` applies as on Packagist), follows
[the installation guide](../user/installation.md) step by step, builds the admin and runs
`tests/FreshInstall/FreshInstallSmokeTest.php` inside the skeleton. The job runs nightly and on pull requests that
touch the installation; before a release, start it by hand (*Actions → Fresh install → Run workflow*). A step that has
to differ from the guide is a docs bug: fix the guide.

`composer bc-check` compares the `@api` surface of the checkout with the newest `v0.5.*` tag (or the tag you pass:
`sh tools/bc-check/check.sh v0.5.0`) using `roave/backward-compatibility-check`. The tool is installed on its own in
`tools/bc-check/`, so its dependencies never meet the bundle's, and it skips `@internal` types. CI runs it on every
push. A reported break is fixed with an adapter or deprecation where possible; otherwise it needs a section in
`UPGRADE.md` with the reason and the maintainer's approval, and only then a matching `<ignored-regex>` in
`.roave-backward-compatibility-check.xml` that names its ticket and UPGRADE section. Admin API and webhook payloads,
templates and Stimulus controllers are outside what the tool sees: compare them with the tag by hand before a release.
