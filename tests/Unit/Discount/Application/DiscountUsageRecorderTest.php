<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Discount\Application;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yiggle\Hive\Discount\Application\DiscountResolver;
use Yiggle\Hive\Discount\Application\DiscountUsageRecorder;
use Yiggle\Hive\Discount\Domain\Model\AppliedDiscount;
use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountType;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Submission\Domain\Event\WizardSubmissionCompletedEvent;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Tests\Support\Discount\InMemoryDiscountCodes;

final class DiscountUsageRecorderTest extends TestCase
{
    public function testRecordsOneUseForTheAppliedDiscount(): void
    {
        $codes = new InMemoryDiscountCodes(new DiscountCode()->setCode('SPRING'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        new DiscountUsageRecorder($codes, $logger)($this->event([
            'first' => [
                'name' => 'Ann',
            ],
            'second' => $this->snapshot('SPRING'),
            'third' => $this->snapshot('OTHER'),
        ]));

        self::assertSame(['SPRING'], $codes->recorded);
    }

    public function testNothingRecordedWithoutDiscount(): void
    {
        $codes = new InMemoryDiscountCodes();

        new DiscountUsageRecorder($codes)($this->event([
            'first' => [
                'name' => 'Ann',
            ],
            'broken' => [
                DiscountResolver::SNAPSHOT => 'garbage',
            ],
        ]));

        self::assertSame([], $codes->recorded);
    }

    public function testWarnsWhenTheCodeWasAlreadyUsedUp(): void
    {
        $codes = new InMemoryDiscountCodes();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(self::anything(), [
            'code' => 'GONE',
            'submission' => 'submission-1',
        ]);

        new DiscountUsageRecorder($codes, $logger)($this->event([
            'last' => $this->snapshot('GONE'),
        ]));

        self::assertSame(['GONE'], $codes->recorded);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(string $code): array
    {
        return [
            DiscountResolver::SNAPSHOT => new AppliedDiscount($code, DiscountType::Fixed, 100)->toArray(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function event(array $data): WizardSubmissionCompletedEvent
    {
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn($data);
        $submission->method('getUuid')->willReturn('submission-1');

        return new WizardSubmissionCompletedEvent(new WizardForm('form'), $submission);
    }
}
