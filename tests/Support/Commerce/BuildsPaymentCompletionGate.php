<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentStatusProcessor;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Builds a PaymentCompletionGate whose status processor only reads in-memory payments.
 *
 * @phpstan-require-extends \PHPUnit\Framework\TestCase
 */
trait BuildsPaymentCompletionGate
{
    private function paymentCompletionGate(
        WizardPaymentInitiatorInterface $initiator,
        InMemoryFormPaymentSettings $settings,
        ?WizardSubmissionRepositoryInterface $submissions = null,
        InMemorySubmissionPayments $payments = new InMemorySubmissionPayments(),
    ): PaymentCompletionGate {
        return new PaymentCompletionGate($initiator, $settings, new PaymentStatusProcessor(
            $submissions ?? $this->createStub(WizardSubmissionRepositoryInterface::class),
            $this->createStub(PaymentProviderRegistryInterface::class),
            $this->createStub(EventDispatcherInterface::class),
            $this->createStub(MessageBusInterface::class),
            $payments,
            new PaymentMailTypes($payments),
        ));
    }
}
