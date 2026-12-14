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

self::assertSame(PaymentStatus::Completed, $provider->fetchPayment('tr_123')->status);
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

How the bundle's own test suites are set up is in [Contributing](../../CONTRIBUTING.md#how-the-bundle-tests-itself).
