<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Export;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Export\PaymentStatusExportColumns;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Submission\Application\Export\CsvCellSanitizer;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;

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
        yield 'full-width equals' => ['＝HYPERLINK("https://evil.tld")'];
        yield 'full-width plus' => ['＋SUM(1, 1)'];
        yield 'full-width minus' => ['－SUM(1, 1)'];
        yield 'full-width at sign' => ['＠SUM(1, 1)'];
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

        $fieldValueMapper = new FieldValueMapper();

        $exporter = new SubmissionCsvExporter(new \Yiggle\FormWizardBundle\Submission\Application\Receipt\SubmissionReceipts($priceCalculator), $fieldValueMapper, $translator, new \Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator());

        $field = $this->createConfiguredStub(WizardField::class, [
            'getName' => 'first_name',
            'getLabel' => 'First name',
            'getType' => 'text',
            'getConfig' => [],
        ]);

        $stepField = $this->createConfiguredStub(WizardStepField::class, [
            'getField' => $field,
        ]);

        $step = $this->createConfiguredStub(WizardStep::class, [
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

        $fieldValueMapper = new FieldValueMapper();

        $field = $this->createConfiguredStub(WizardField::class, [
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

        $stepField = $this->createConfiguredStub(WizardStepField::class, [
            'getField' => $field,
        ]);

        $step = $this->createConfiguredStub(WizardStep::class, [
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

        $fieldValueMapper = new FieldValueMapper();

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

        $fieldValueMapper = new FieldValueMapper();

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

    private static function commerceExporter(PriceCalculatorInterface $prices, FieldValueMapper $values, TranslatorInterface $translator, CommerceFeature $commerce): SubmissionCsvExporter
    {
        return new SubmissionCsvExporter(new \Yiggle\FormWizardBundle\Submission\Application\Receipt\SubmissionReceipts($prices), $values, $translator, new \Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator(), commerce: $commerce, columns: [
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
                    'yiggle_form_wizard.submission.csv.date' => 'Submission Date',
                    'yiggle_form_wizard.submission.csv.reference_id' => 'Reference ID',
                    'yiggle_form_wizard.submission.csv.total_paid' => 'Total Paid',
                    'yiggle_form_wizard.submission.csv.total_excl_vat' => 'Total excl. VAT',
                    'yiggle_form_wizard.submission.csv.vat' => 'VAT',
                    'yiggle_form_wizard.submission.csv.row_price' => 'Row Price',
                    'yiggle_form_wizard.submission.csv.status' => 'Status',
                    'yiggle_form_wizard.commerce.csv.payment_status' => 'Payment status',
                    'yiggle_form_wizard.submission.status.completed' => 'Completed',
                    default => $id,
                }
            );

        return $translator;
    }
}
