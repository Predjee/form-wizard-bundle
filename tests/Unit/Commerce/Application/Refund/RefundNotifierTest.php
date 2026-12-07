<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Refund;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Commerce\Application\Refund\RefundCalculator;
use Yiggle\Hive\Commerce\Application\Refund\RefundNotifier;
use Yiggle\Hive\Commerce\Domain\Event\OrderRefundedEvent;
use Yiggle\Hive\Commerce\Domain\Mail\StatusMailType;
use Yiggle\Hive\Commerce\Domain\Model\Refund;
use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Webhook\Webhook;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Mail\Application\Message\SendStatusMail;
use Yiggle\Hive\Tests\Support\Commerce\RefundFixtures;
use Yiggle\Hive\Tests\Support\Shared\RecordingBus;
use Yiggle\Hive\Webhook\Application\EventListener\WebhookTrigger;
use Yiggle\Hive\Webhook\Application\Message\SendWebhook;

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
