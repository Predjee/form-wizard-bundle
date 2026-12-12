<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Ordering\Application\Refund;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Webhook\Webhook;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Notification\Application\Mail\Message\SendStatusMail;
use Yiggle\Hive\Notification\Application\Webhook\EventListener\WebhookTrigger;
use Yiggle\Hive\Notification\Application\Webhook\Message\SendWebhook;
use Yiggle\Hive\Ordering\Application\Refund\RefundCalculator;
use Yiggle\Hive\Ordering\Application\Refund\RefundNotifier;
use Yiggle\Hive\Ordering\Domain\Event\OrderRefundedEvent;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Tests\Support\Ordering\RefundFixtures;
use Yiggle\Hive\Tests\Support\Shared\RecordingBus;

final class RefundNotifierTest extends TestCase
{
    public function testEachRefundMailsTheCustomerAndCallsTheRefundWebhooksOnce(): void
    {
        [$order, $payment] = RefundFixtures::paidOrder();
        $form = $order->getSubmission()->getForm();
        $form->changeMailSettings($form->getMailSettings()->withStatusMail(StatusMailType::PaymentRefunded, new StatusMail(true)));
        $form->connectWebhooks([
            new Webhook('refunds', 'https://hooks.example/refunds', [WebhookEvent::Refunded], 'secret'),
            new Webhook('completed', 'https://hooks.example/completed', [WebhookEvent::Completed], 'secret'),
        ]);
        $plan = RefundCalculator::plan($order, [], null);
        $refund = new Refund($order, $payment, 2, 'dialog', $plan->amount->minor, $plan->lines, new \DateTimeImmutable());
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
        $refund = new Refund($order, $payment, 1, 'dialog', $plan->amount->minor, $plan->lines, new \DateTimeImmutable());
        $bus = new RecordingBus();

        new RefundNotifier($bus, new WebhookTrigger($bus))(new OrderRefundedEvent($order, 'refund:' . $refund->getId(), $refund));

        self::assertSame([], $bus->dispatched);
    }
}
