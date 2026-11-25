<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\UserInterface\Controller\Website;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentStatusProcessor;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Website\PaymentWebhookController;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;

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
}
