<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Discount;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountCodeHolds;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountSnapshotProcessor;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Flow\SubmittedDataRejected;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\FixedDiscountHolder;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryDiscountCodes;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;

final class DiscountSnapshotProcessorTest extends TestCase
{
    private InMemoryDiscountCodes $codes;

    private FixedDiscountHolder $holder;

    private InMemoryFormPaymentSettings $paymentSettings;

    private WizardForm $form;

    private DiscountSnapshotProcessor $processor;

    #[\Override]
    protected function setUp(): void
    {
        $clock = new MockClock('2026-06-01 12:00:00');
        $this->codes = new InMemoryDiscountCodes(
            new DiscountCode()->setCode('ONCE')->setValue(10)->setMaxUses(1),
            new DiscountCode()->setCode('SPRING')->setValue(10),
        );
        $this->holder = new FixedDiscountHolder();
        $this->paymentSettings = new InMemoryFormPaymentSettings();
        $this->form = new WizardForm('form');
        $this->paymentSettings->save($this->form, new PaymentSettings(discountCodesEnabled: true));
        $this->processor = new DiscountSnapshotProcessor(
            new DiscountResolver($this->codes, $clock, $this->paymentSettings, $this->holder),
            new DiscountCodeHolds($this->codes, $this->holder, 30, $clock),
        );
    }

    public function testSingleUseCodeIsStoredWithItsHolder(): void
    {
        $data = $this->processor->process($this->form, $this->typed('once'));

        self::assertSame([
            'code' => 'ONCE',
            'type' => 'percentage',
            'value' => 10,
            'hold' => 'visitor-a',
        ], $data['step'][DiscountResolver::SNAPSHOT] ?? null);
        self::assertArrayNotHasKey(DiscountResolver::CODE_FIELD, $data['step']);
    }

    public function testSharedCodeIsStoredWithoutHolder(): void
    {
        $data = $this->processor->process($this->form, $this->typed('spring'));

        self::assertSame([
            'code' => 'SPRING',
            'type' => 'percentage',
            'value' => 10,
        ], $data['step'][DiscountResolver::SNAPSHOT] ?? null);
    }

    public function testSecondVisitorWithTheSameSingleUseCodeIsRefused(): void
    {
        $this->processor->process($this->form, $this->typed('ONCE'));
        $this->holder->id = 'visitor-b';

        $this->expectException(SubmittedDataRejected::class);

        $this->processor->process($this->form, $this->typed('ONCE'));
    }

    public function testTypedCodeThatNoLongerWorksIsRefusedInsteadOfDropped(): void
    {
        $this->expectException(SubmittedDataRejected::class);

        $this->processor->process($this->form, $this->typed('UNKNOWN'));
    }

    public function testCodesAreIgnoredOnAFormWithoutDiscountCodes(): void
    {
        $this->paymentSettings->save($this->form, new PaymentSettings(discountCodesEnabled: false));

        self::assertSame([
            'step' => [
                'name' => 'Ann',
            ],
        ], $this->processor->process($this->form, $this->typed('UNKNOWN')));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function typed(string $code): array
    {
        return [
            'step' => [
                'name' => 'Ann',
                DiscountResolver::CODE_FIELD => $code,
            ],
        ];
    }
}
