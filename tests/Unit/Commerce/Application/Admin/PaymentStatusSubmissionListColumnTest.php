<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Admin;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\PaymentStatusSubmissionListColumn;
use Yiggle\FormWizardBundle\Commerce\Application\Export\LatestPaymentStatusesInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

final class PaymentStatusSubmissionListColumnTest extends TestCase
{
    public function testEverySubmissionOfThePageGetsTheStateOfItsLatestPaymentInOneLookup(): void
    {
        $payments = $this->createMock(LatestPaymentStatusesInterface::class);
        $payments->expects(self::once())->method('latestStatusesOf')->with(['paid', 'free'])
            ->willReturn([
                'paid' => PaymentStatus::Completed,
            ]);

        $columns = (new PaymentStatusSubmissionListColumn($payments))->columns([$this->submission('paid'), $this->submission('free')], 'en');

        self::assertSame([
            'paid' => [
                'paymentStatus' => 'completed',
            ],
            'free' => [
                'paymentStatus' => null,
            ],
        ], $columns);
    }

    public function testAnEmptyPageNeedsNoLookup(): void
    {
        $payments = $this->createMock(LatestPaymentStatusesInterface::class);
        $payments->expects(self::never())->method('latestStatusesOf');

        self::assertSame([], (new PaymentStatusSubmissionListColumn($payments))->columns([], 'en'));
    }

    private function submission(string $uuid): WizardSubmissionInterface
    {
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getUuid')->willReturn($uuid);

        return $submission;
    }
}
