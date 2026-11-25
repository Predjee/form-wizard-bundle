<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Domain\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;

final class PaymentStatusTest extends TestCase
{
    #[DataProvider('transitions')]
    public function testAllowedTransitions(PaymentStatus $from, PaymentStatus $to, bool $allowed): void
    {
        self::assertSame($allowed, $from->canTransitionTo($to));
    }

    /**
     * @return iterable<string, array{PaymentStatus, PaymentStatus, bool}>
     */
    public static function transitions(): iterable
    {
        $allowed = [
            'open' => ['open', 'pending', 'completed', 'cancelled', 'failed', 'expired', 'refunded'],
            'pending' => ['open', 'pending', 'completed', 'cancelled', 'failed', 'expired', 'refunded'],
            'completed' => ['completed', 'refunded'],
            'cancelled' => ['open', 'pending', 'completed', 'cancelled', 'failed', 'expired', 'refunded'],
            'failed' => ['open', 'pending', 'completed', 'cancelled', 'failed', 'expired', 'refunded'],
            'expired' => ['open', 'pending', 'completed', 'cancelled', 'failed', 'expired', 'refunded'],
            'refunded' => ['refunded'],
        ];
        foreach (PaymentStatus::cases() as $from) {
            foreach (PaymentStatus::cases() as $to) {
                yield $from->value . ' to ' . $to->value => [$from, $to, in_array($to->value, $allowed[$from->value], true)];
            }
        }
    }

    public function testFinalStatuses(): void
    {
        foreach (PaymentStatus::cases() as $status) {
            self::assertSame(! in_array($status, [PaymentStatus::Open, PaymentStatus::Pending], true), $status->isFinal());
        }
    }
}
