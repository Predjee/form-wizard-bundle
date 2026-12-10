<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\UserInterface\Controller\Website;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\Hive\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\Hive\Commerce\Application\Payment\PaymentStatusProcessor;
use Yiggle\Hive\Commerce\UserInterface\Controller\Website\PaymentWebhookController;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\Hive\Tests\Support\Commerce\InMemorySubmissionPayments;

final class PaymentWebhookControllerTest extends TestCase
{
    public function testUnknownTransactionIsLoggedAndAcknowledgedWithoutDetails(): void
    {
        $repo = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $registry = $this->createMock(PaymentProviderRegistryInterface::class);
        $registry->expects(self::never())->method('get');
        $processor = new PaymentStatusProcessor(
            $repo,
            $registry,
            $this->createStub(EventDispatcherInterface::class),
            $this->createStub(MessageBusInterface::class),
            $payments = new InMemorySubmissionPayments(),
            new PaymentMailTypes($payments),
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('notice')->with(
            'Payment webhook: Transaction ID not found in database (yet)',
            [
                'provider' => 'test',
                'id' => 'unknown',
            ],
        );
        $controller = new PaymentWebhookController($processor, $logger);
        $response = $controller(Request::create('/wizard/webhook/test', 'POST', [
            'id' => 'unknown',
        ]), 'test');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', $response->getContent());
    }

    public function testAJsonBodyThatIsNoObjectIsAMissingId(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Payment webhook: Missing transaction ID');
        $processor = new PaymentStatusProcessor(
            $this->createStub(WizardSubmissionRepositoryInterface::class),
            $this->createStub(PaymentProviderRegistryInterface::class),
            $this->createStub(EventDispatcherInterface::class),
            $this->createStub(MessageBusInterface::class),
            $payments = new InMemorySubmissionPayments(),
            new PaymentMailTypes($payments),
        );

        $response = new PaymentWebhookController($processor, $logger)(Request::create('/wizard/webhook/test', 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: '"tr_123"'), 'test');

        self::assertSame(400, $response->getStatusCode());
    }
}
