<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Discount;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryDiscountCodes;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;

final class DiscountResolverTest extends TestCase
{
    private DiscountResolver $resolver;

    private WizardForm $form;

    private InMemoryFormPaymentSettings $paymentSettings;

    protected function setUp(): void
    {
        $this->paymentSettings = new InMemoryFormPaymentSettings();
        $this->resolver = new DiscountResolver(new InMemoryDiscountCodes(
            new DiscountCode()->setCode('SPRING')->setValue(10),
            new DiscountCode()->setCode('EXPIRED')->setValue(10)->setValidUntil(new \DateTimeImmutable('2026-05-31')),
        ), new MockClock('2026-06-01 12:00:00'), $this->paymentSettings);

        $this->form = new WizardForm('form');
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
