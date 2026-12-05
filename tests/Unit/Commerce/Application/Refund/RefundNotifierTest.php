<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Refund;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundCalculator;
use Yiggle\FormWizardBundle\Commerce\Application\Refund\RefundNotifier;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\OrderRefundedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Refund;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\Webhook;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookEvent;
use Yiggle\FormWizardBundle\Mail\Application\Message\SendStatusMail;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\RefundFixtures;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingBus;
use Yiggle\FormWizardBundle\Webhook\Application\EventListener\WebhookTrigger;
use Yiggle\FormWizardBundle\Webhook\Application\Message\SendWebhook;

final class RefundNotifierTest extends TestCase
{
    public function testEachRefundMailsTheCustomerAndCallsTheRefundWebhooksOnce(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $form = $order->getSubmission()->getForm();
        $form->setMailSettings($form->getMailSettings()->withStatusMail(StatusMailType::PaymentRefunded, new StatusMail(true)));
        $form->setWebhooks([
            new Webhook('refunds', 'https://hooks.example/refunds', [WebhookEvent::Refunded], 'secret'),
            new Webhook('completed', 'https://hooks.example/completed', [WebhookEvent::Completed], 'secret'),
        ]);
        $plan = RefundCalculator::plan($order, [], null);
        $refund = new Refund($order, $payment, 2, 'dialog', $plan->amount->cents, $plan->lines, new \DateTimeImmutable());
        $bus = new RecordingBus();

        new RefundNotifier($bus, new WebhookTrigger($bus))(new OrderRefundedEvent($order, 'refund:' . $refund->getId(), $refund));

        self::assertEquals([
            new SendStatusMail('refund-submission', 'payment_refunded', '2'),
            new SendWebhook('refund-submission', 'refunds', 'submission.refunded', '2'),
        ], $bus->dispatched);
    }

    public function testTheRefundMailIsOffByDefault(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $plan = RefundCalculator::plan($order, [], null);
        $refund = new Refund($order, $payment, 1, 'dialog', $plan->amount->cents, $plan->lines, new \DateTimeImmutable());
        $bus = new RecordingBus();

        new RefundNotifier($bus, new WebhookTrigger($bus))(new OrderRefundedEvent($order, 'refund:' . $refund->getId(), $refund));

        self::assertSame([], $bus->dispatched);
    }
}
