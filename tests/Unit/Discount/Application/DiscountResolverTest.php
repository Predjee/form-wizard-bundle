<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Discount\Application;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Discount\Application\DiscountResolver;
use Yiggle\Hive\Discount\Domain\Model\AppliedDiscount;
use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountType;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Tests\Support\Discount\InMemoryDiscountCodes;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;

final class DiscountResolverTest extends TestCase
{
    private DiscountResolver $resolver;

    private Form $form;

    private InMemoryFormPaymentSettings $paymentSettings;

    protected function setUp(): void
    {
        $this->paymentSettings = new InMemoryFormPaymentSettings();
        $this->resolver = new DiscountResolver(new InMemoryDiscountCodes(
            new DiscountCode()->changeCode('SPRING')->changeValue(10),
            new DiscountCode()->changeCode('EXPIRED')->changeValue(10)->changeValidity(null, new \DateTimeImmutable('2026-05-31')),
        ), new MockClock('2026-06-01 12:00:00'), $this->paymentSettings);

        $this->form = new Form('form');
        $this->paymentSettings->save($this->form, new PaymentSettings(discountCodesEnabled: true));
    }

    public function testNothingWhenTheFormHasNoDiscountCodes(): void
    {
        $this->paymentSettings->save($this->form, new PaymentSettings(discountCodesEnabled: false));

        self::assertNull($this->resolver->resolve($this->form, $this->typed('SPRING')));
    }

    public function testTypedCodeIsLookedUpCaseInsensitively(): void
    {
        self::assertEquals(
            new AppliedDiscount('SPRING', DiscountType::Percentage, 10),
            $this->resolver->resolve($this->form, $this->typed(' spring ')),
        );
    }

    public function testUnknownExpiredAndBlankCodesGiveNothing(): void
    {
        self::assertNull($this->resolver->resolve($this->form, $this->typed('NOPE')));
        self::assertNull($this->resolver->resolve($this->form, $this->typed('EXPIRED')));
        self::assertNull($this->resolver->resolve($this->form, $this->typed('  ')));
    }

    public function testStoredSnapshotWinsOverTheCurrentCode(): void
    {
        // The code has expired since, but the stored submission keeps the discount it was made with.
        $data = [
            'first' => 'not a step',
            'last' => [
                DiscountResolver::SNAPSHOT => new AppliedDiscount('EXPIRED', DiscountType::Fixed, 300)->toArray(),
            ],
        ];

        self::assertEquals(new AppliedDiscount('EXPIRED', DiscountType::Fixed, 300), $this->resolver->resolve($this->form, $data));
    }

    public function testWithoutRepositoryNoCodeIsUsable(): void
    {
        self::assertNull(new DiscountResolver()->resolve($this->form, $this->typed('SPRING')));
    }

    public function testSnapshotReplacesAValidCode(): void
    {
        $data = $this->typed('spring');
        $data['last']['name'] = 'Ann';

        self::assertSame([
            'last' => [
                'name' => 'Ann',
                DiscountResolver::SNAPSHOT => [
                    'code' => 'SPRING',
                    'type' => 'percentage',
                    'value' => 10,
                ],
            ],
        ], $this->resolver->snapshot($this->form, $data));
    }

    public function testSnapshotDropsAnInvalidCode(): void
    {
        self::assertSame([
            'last' => [],
        ], $this->resolver->snapshot($this->form, $this->typed('EXPIRED')));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function typed(string $code): array
    {
        return [
            'last' => [
                DiscountResolver::CODE_FIELD => $code,
            ],
        ];
    }
}
