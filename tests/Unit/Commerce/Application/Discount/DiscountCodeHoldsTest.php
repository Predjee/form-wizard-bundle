<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Discount;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountCodeHolds;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountCodeTaken;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Submission\Application\Flow\SubmittedDataRejected;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\FixedDiscountHolder;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryDiscountCodes;

final class DiscountCodeHoldsTest extends TestCase
{
    private InMemoryDiscountCodes $codes;

    private FixedDiscountHolder $holder;

    private MockClock $clock;

    private DiscountCodeHolds $holds;

    #[\Override]
    protected function setUp(): void
    {
        $this->codes = new InMemoryDiscountCodes(
            new DiscountCode()->setCode('ONCE')->setValue(10)->setMaxUses(1),
            new DiscountCode()->setCode('SHARED')->setValue(10)->setMaxUses(50),
        );
        $this->holder = new FixedDiscountHolder();
        $this->clock = new MockClock('2026-06-01 12:00:00');
        $this->holds = new DiscountCodeHolds($this->codes, $this->holder, 30, $this->clock);
    }

    public function testSingleUseCodeIsHeldForTheVisitorUntilTheReservationEnds(): void
    {
        $data = $this->holds->hold($this->snapshot('ONCE'));

        self::assertSame('visitor-a', $data['step'][DiscountResolver::SNAPSHOT]['hold'] ?? null);
        self::assertEquals(['visitor-a', new \DateTimeImmutable('2026-06-01 12:30:00')], $this->codes->holds['ONCE']);
    }

    public function testSharedCodeIsNotHeld(): void
    {
        $data = $this->holds->hold($this->snapshot('SHARED'));

        self::assertSame($this->snapshot('SHARED'), $data);
        self::assertSame([], $this->codes->holds);
    }

    public function testCodeHeldByAnotherVisitorIsRefused(): void
    {
        $this->holds->hold($this->snapshot('ONCE'));
        $this->holder->id = 'visitor-b';

        $this->expectException(SubmittedDataRejected::class);
        $this->expectExceptionMessage(DiscountResolver::INVALID_MESSAGE);

        $this->holds->hold($this->snapshot('ONCE'));
    }

    public function testSameVisitorSubmittingAgainKeepsTheCode(): void
    {
        $this->holds->hold($this->snapshot('ONCE'));

        self::assertSame('visitor-a', $this->holds->hold($this->snapshot('ONCE'))['step'][DiscountResolver::SNAPSHOT]['hold'] ?? null);
    }

    public function testReleasedCodeCanBeUsedByAnotherVisitor(): void
    {
        $held = $this->holds->hold($this->snapshot('ONCE'));
        $this->holds->release($held);
        $this->holder->id = 'visitor-b';

        self::assertSame('visitor-b', $this->holds->hold($this->snapshot('ONCE'))['step'][DiscountResolver::SNAPSHOT]['hold'] ?? null);
    }

    public function testExpiredHoldCanBeTakenOver(): void
    {
        $this->holds->hold($this->snapshot('ONCE'));
        $this->clock->modify('+31 minutes');
        $this->holder->id = 'visitor-b';

        self::assertSame('visitor-b', $this->holds->hold($this->snapshot('ONCE'))['step'][DiscountResolver::SNAPSHOT]['hold'] ?? null);
    }

    public function testRenewingExtendsTheHold(): void
    {
        $held = $this->holds->hold($this->snapshot('ONCE'));
        $this->clock->modify('+20 minutes');

        $this->holds->renew($held);

        self::assertEquals(['visitor-a', new \DateTimeImmutable('2026-06-01 12:50:00')], $this->codes->holds['ONCE']);
    }

    public function testRenewingFailsOnceAnotherVisitorTookTheCode(): void
    {
        $held = $this->holds->hold($this->snapshot('ONCE'));
        $this->holds->release($held);
        $this->holder->id = 'visitor-b';
        $this->holds->hold($this->snapshot('ONCE'));

        $this->expectException(DiscountCodeTaken::class);

        $this->holds->renew($held);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function snapshot(string $code): array
    {
        return [
            'step' => [
                'name' => 'Ann',
                DiscountResolver::SNAPSHOT => [
                    'code' => $code,
                    'type' => DiscountType::Percentage->value,
                    'value' => 10,
                ],
            ],
        ];
    }
}
