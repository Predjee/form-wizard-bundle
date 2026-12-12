<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Application\Webhook\Admin;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Notification\Application\Webhook\Admin\WebhookDeliverySummary;
use Yiggle\Hive\Notification\Domain\Model\WebhookAttempt;

final class WebhookDeliverySummaryTest extends TestCase
{
    public function testNoAttemptsGiveNoSummary(): void
    {
        self::assertSame([], WebhookDeliverySummary::of([]));
    }

    public function testTheNewestAttemptIsTheLastDeliveryPerWebhook(): void
    {
        $summary = WebhookDeliverySummary::of([
            $this->deliveryAttempt(1, 'a', '2026-12-01 10:00', 204, null),
            $this->deliveryAttempt(2, 'b', '2026-12-01 11:00', 500, 'The receiver answered 500.'),
            $this->deliveryAttempt(3, 'a', '2026-12-01 12:00', null, 'Timeout'),
        ]);

        self::assertSame(['a', 'b'], array_keys($summary));
        self::assertSame('2026-12-01T12:00:00+00:00', $summary['a']['last']['attemptedAt']);
        self::assertFalse($summary['a']['last']['succeeded']);
        self::assertSame('Timeout', $summary['a']['last']['error']);
        self::assertSame(['2026-12-01T12:00:00+00:00', '2026-12-01T10:00:00+00:00'], array_column($summary['a']['attempts'], 'attemptedAt'));
        self::assertSame(500, $summary['b']['last']['statusCode']);
        self::assertFalse($summary['b']['last']['succeeded']);
    }

    public function testASuccessfulDeliveryCarriesItsDetails(): void
    {
        $summary = WebhookDeliverySummary::of([$this->deliveryAttempt(7, 'a', '2026-12-01 09:30', 200, null)]);

        self::assertSame([
            'attemptedAt' => '2026-12-01T09:30:00+00:00',
            'event' => 'submission.completed',
            'succeeded' => true,
            'statusCode' => 200,
            'error' => null,
            'durationMs' => 42,
            'reference' => 'submission-7',
        ], $summary['a']['last']);
    }

    public function testAttemptsAtTheSameMomentAreOrderedByTheirId(): void
    {
        $summary = WebhookDeliverySummary::of([
            $this->deliveryAttempt(1, 'a', '2026-12-01 10:00', 500, 'The receiver answered 500.'),
            $this->deliveryAttempt(2, 'a', '2026-12-01 10:00', 204, null),
        ]);

        self::assertTrue($summary['a']['last']['succeeded']);
    }

    private function deliveryAttempt(int $id, string $webhookId, string $at, ?int $status, ?string $error): WebhookAttempt
    {
        $attempt = new WebhookAttempt('form', $webhookId, 'submission-' . $id, 'submission.completed', 'https://example.com/hook', $status, $error, 42);
        $reflection = new \ReflectionObject($attempt);
        $reflection->getProperty('id')->setValue($attempt, $id);
        $reflection->getProperty('attemptedAt')->setValue($attempt, new \DateTimeImmutable($at, new \DateTimeZone('UTC')));

        return $attempt;
    }
}
