<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Application\Export;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Export\CsvCellSanitizer;
use Yiggle\FormWizardBundle\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Application\Service\FieldValueMapperInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Export\PaymentStatusExportColumns;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFieldInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepFieldInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\InMemorySubmissionPayments;

final class SubmissionCsvExporterTest extends TestCase
{
    #[DataProvider('dangerousCellProvider')]
    public function testItSanitizesFormulaPrefixes(string $value): void
    {
        self::assertSame("'" . $value, new CsvCellSanitizer()->sanitize($value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dangerousCellProvider(): iterable
    {
        yield 'equals' => ['=HYPERLINK("https://evil.tld")'];
        yield 'plus' => ['+SUM(1, 1)'];
        yield 'minus' => ['-SUM(1, 1)'];
        yield 'at sign' => ['@SUM(1, 1)'];
        yield 'tab' => ["\t=SUM(1, 1)"];
        yield 'carriage return' => ["\r=SUM(1, 1)"];
    }

    #[DataProvider('safeGeneratedCellProvider')]
    public function testItLeavesGeneratedAmountsAndDatesUnchanged(string $value): void
    {
        self::assertSame($value, new CsvCellSanitizer()->sanitize($value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeGeneratedCellProvider(): iterable
    {
        yield 'amount' => ['12,50'];
        yield 'date' => ['01-04-2026 10:00'];
        yield 'plain header' => ['Submission Date'];
    }

    public function testItBuildsHeadersAndRowsWithoutPaymentColumnsWhenPaymentModeIsNone(): void
    {
        $translator = $this->createTranslatorStub();

        $priceCalculator = $this->createMock(PriceCalculatorInterface::class);
        $priceCalculator
            ->expects(self::never())
            ->method('getReceipt');

        $fieldValueMapper = $this->createStub(FieldValueMapperInterface::class);
        $fieldValueMapper
            ->method('mapFromConfig')
            ->willReturnCallback(static fn (mixed $value): mixed => $value);

        $exporter = new SubmissionCsvExporter($priceCalculator, $fieldValueMapper, $translator, new \Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator());

        $field = $this->createConfiguredStub(WizardFieldInterface::class, [
            'getName' => 'first_name',
            'getLabel' => 'First name',
            'getType' => 'text',
            'getConfig' => [],
        ]);

        $stepField = $this->createConfiguredStub(WizardStepFieldInterface::class, [
            'getField' => $field,
        ]);

        $step = $this->createConfiguredStub(WizardStepInterface::class, [
            'getUuid' => 'step-1',
            'getStepFields' => [$stepField],
        ]);

        $wizard = $this->createConfiguredStub(WizardFormInterface::class, [
            'getSteps' => [$step],
        ]);

        $submission = $this->createConfiguredStub(WizardSubmissionInterface::class, [
            'getData' => [
                'step-1' => [
                    'first_name' => 'Michel',
                ],
            ],
            'getCreatedAt' => new \DateTimeImmutable('2026-04-01 10:00:00'),
            'getUuid' => 'sub-123',
        ]);

        $headers = $exporter->buildHeaders($wizard);
        $rows = $exporter->rowsForSubmission($wizard, $submission);

        self::assertSame(
            ['Submission Date', 'Reference ID', 'First name'],
            $headers
        );

        self::assertCount(1, $rows);
        self::assertSame([
            'Submission Date' => '01-04-2026 10:00',
            'Reference ID' => 'sub-123',
            'First name' => 'Michel',
        ], $rows[0]);
        self::assertArrayNotHasKey('Total Paid', $rows[0]);
    }

    public function testItBuildsHeadersAndRowsWithPaymentColumnsWhenPaymentIsCompleted(): void
    {
        $translator = $this->createTranslatorStub();

        $receipt = new WizardReceipt(
            lines: [
                new ReceiptLine(
                    label: 'Registration',
                    amountCents: 1250,
                    groupKey: 'participants',
                    groupTitle: 'Participants',
                    itemTitle: '# 1',
                ),
            ],
            totalInCents: 1250,
        );

        $priceCalculator = $this->createMock(PriceCalculatorInterface::class);
        $priceCalculator
            ->expects(self::once())
            ->method('getReceipt')
            ->willReturn($receipt);

        $fieldValueMapper = $this->createStub(FieldValueMapperInterface::class);
        $fieldValueMapper
            ->method('mapFromConfig')
            ->willReturnCallback(static fn (mixed $value): mixed => $value);

        $field = $this->createConfiguredStub(WizardFieldInterface::class, [
            'getName' => 'participants',
            'getLabel' => 'Participants',
            'getType' => 'wizard_repeatable_group',
            'getConfig' => [
                'rowFields' => [
                    [
                        'name' => 'name',
                        'label' => 'Name',
                    ],
                ],
            ],
        ]);

        $stepField = $this->createConfiguredStub(WizardStepFieldInterface::class, [
            'getField' => $field,
        ]);

        $step = $this->createConfiguredStub(WizardStepInterface::class, [
            'getUuid' => 'step-1',
            'getStepFields' => [$stepField],
        ]);

        $wizard = $this->createConfiguredStub(WizardFormInterface::class, [
            'getSteps' => [$step],
        ]);

        $exporter = self::commerceExporter($priceCalculator, $fieldValueMapper, $translator, new CommerceFeature(true, new FormPaymentProfile(InMemoryFormPaymentSettings::with($wizard, new PaymentSettings(PaymentMode::Required)))));

        $submission = $this->createConfiguredStub(WizardSubmissionInterface::class, [
            'getStatus' => SubmissionStatus::Completed,
            'getData' => [
                'step-1' => [
                    'participants' => [
                        [
                            'name' => 'Anna',
                        ],
                    ],
                ],
            ],
            'getCreatedAt' => new \DateTimeImmutable('2026-04-01 10:00:00'),
            'getUuid' => 'sub-456',
        ]);

        $headers = $exporter->buildHeaders($wizard);
        $rows = $exporter->rowsForSubmission($wizard, $submission);

        self::assertSame(
            [
                'Submission Date',
                'Reference ID',
                'Total Paid',
                'Total excl. VAT',
                'VAT',
                'Status',
                'Payment status',
                'Participants - Name',
                'Participants - Row Price',
            ],
            $headers
        );

        self::assertCount(1, $rows);
        self::assertSame('01-04-2026 10:00', $rows[0]['Submission Date']);
        self::assertSame('sub-456', $rows[0]['Reference ID']);
        self::assertSame('12,50', $rows[0]['Total Paid']);
        self::assertSame('Completed', $rows[0]['Status']);
        self::assertSame('Anna', $rows[0]['Participants - Name']);
        self::assertSame('12,50', $rows[0]['Participants - Row Price']);
    }

    public function testItSkipsSubmissionWhenPaymentIsRequiredButNotCompleted(): void
    {
        $translator = $this->createTranslatorStub();

        $priceCalculator = $this->createMock(PriceCalculatorInterface::class);
        $priceCalculator
            ->expects(self::never())
            ->method('getReceipt');

        $fieldValueMapper = $this->createStub(FieldValueMapperInterface::class);

        $wizard = $this->createConfiguredStub(WizardFormInterface::class, [
            'getSteps' => [],
        ]);

        $exporter = self::commerceExporter($priceCalculator, $fieldValueMapper, $translator, new CommerceFeature(true, new FormPaymentProfile(InMemoryFormPaymentSettings::with($wizard, new PaymentSettings(PaymentMode::Required)))));

        $submission = $this->createConfiguredStub(WizardSubmissionInterface::class, [
            'getStatus' => SubmissionStatus::AwaitingPayment,
        ]);

        self::assertSame([], $exporter->rowsForSubmission($wizard, $submission));
    }

    public function testItAlsoExportsAfterwardPaymentsWhenCompleted(): void
    {
        $translator = $this->createTranslatorStub();

        $priceCalculator = $this->createMock(PriceCalculatorInterface::class);
        $priceCalculator
            ->expects(self::once())
            ->method('getReceipt')
            ->willReturn(new WizardReceipt([], 500));

        $fieldValueMapper = $this->createStub(FieldValueMapperInterface::class);

        $wizard = $this->createConfiguredStub(WizardFormInterface::class, [
            'getSteps' => [],
        ]);

        $exporter = self::commerceExporter($priceCalculator, $fieldValueMapper, $translator, new CommerceFeature(true, new FormPaymentProfile(InMemoryFormPaymentSettings::with($wizard, new PaymentSettings(PaymentMode::Afterward)))));

        $submission = $this->createConfiguredStub(WizardSubmissionInterface::class, [
            'getStatus' => SubmissionStatus::Completed,
            'getData' => [],
            'getCreatedAt' => new \DateTimeImmutable('2026-04-01 10:00:00'),
            'getUuid' => 'sub-789',
        ]);

        $headers = $exporter->buildHeaders($wizard);
        $rows = $exporter->rowsForSubmission($wizard, $submission);

        self::assertSame(
            ['Submission Date', 'Reference ID', 'Total Paid', 'Total excl. VAT', 'VAT', 'Status', 'Payment status'],
            $headers
        );

        self::assertCount(1, $rows);
        self::assertSame('5,00', $rows[0]['Total Paid']);
    }

    private static function commerceExporter(PriceCalculatorInterface $prices, FieldValueMapperInterface $values, TranslatorInterface $translator, CommerceFeature $commerce): SubmissionCsvExporter
    {
        return new SubmissionCsvExporter($prices, $values, $translator, new \Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator(), commerce: $commerce, columns: [
            new PaymentStatusExportColumns(new InMemorySubmissionPayments(), $commerce, $translator),
        ]);
    }

    private function createTranslatorStub(): TranslatorInterface
    {
        $translator = $this->createStub(TranslatorInterface::class);

        $translator
            ->method('trans')
            ->willReturnCallback(
                static fn (string $id, array $parameters = [], ?string $domain = null): string => match ($id) {
                    'yiggle_form_wizard.export.date' => 'Submission Date',
                    'yiggle_form_wizard.export.reference_id' => 'Reference ID',
                    'yiggle_form_wizard.export.total_paid' => 'Total Paid',
                    'yiggle_form_wizard.export.total_excl_vat' => 'Total excl. VAT',
                    'yiggle_form_wizard.export.vat' => 'VAT',
                    'yiggle_form_wizard.export.row_price' => 'Row Price',
                    'yiggle_form_wizard.export.status' => 'Status',
                    'yiggle_form_wizard.export.payment_status' => 'Payment status',
                    'yiggle_form_wizard.submission_status.completed' => 'Completed',
                    default => $id,
                }
            );

        return $translator;
    }
}
