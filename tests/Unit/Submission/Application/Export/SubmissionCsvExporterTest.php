<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Export;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Payment\Application\Export\PaymentStatusExportColumns;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Submission\Application\Export\CsvCellSanitizer;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;
use Yiggle\Hive\Tests\Support\Submission\FieldValueMappers;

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

        $fieldValueMapper = FieldValueMappers::core();

        $exporter = new SubmissionCsvExporter(new \Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts($priceCalculator), $fieldValueMapper, $translator, new \Yiggle\Hive\Form\Application\Condition\ConditionEvaluator(), new \Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])));

        $field = new Field();
        $field->rename('first_name');
        $field->relabel('First name');
        $field->changeType('text');
        $field->configure([]);

        $step = new Step('step-1');
        $step->addStepField(new StepField($step, $field));

        $form = $this->createConfiguredStub(FormInterface::class, [
            'getSteps' => [$step],
            'getOrderedSteps' => [$step],
        ]);

        $submission = $this->createConfiguredStub(SubmissionInterface::class, [
            'getDefinition' => FormDefinition::of($form),
            'answeredForm' => $form,
            'getData' => [
                'step-1' => [
                    'first_name' => 'Michel',
                ],
            ],
            'getCreatedAt' => new \DateTimeImmutable('2026-04-01 10:00:00'),
            'getUuid' => 'sub-123',
            'getReference' => 'K7M4-Q2XP',
        ]);

        $headers = $exporter->buildHeaders($form);
        $rows = $exporter->rowsForSubmission($form, $submission);

        self::assertSame(
            ['Submission Date', 'Reference', 'First name'],
            $headers
        );

        self::assertCount(1, $rows);
        self::assertSame([
            'Submission Date' => '01-04-2026 10:00',
            'Reference' => 'K7M4-Q2XP',
            'First name' => 'Michel',
        ], $rows[0]);
        self::assertArrayNotHasKey('Total Paid', $rows[0]);
    }

    public function testItBuildsHeadersAndRowsWithPaymentColumnsWhenPaymentIsCompleted(): void
    {
        $translator = $this->createTranslatorStub();

        $receipt = new Receipt(
            lines: [
                new ReceiptLine(
                    label: 'Registration',
                    amountMinor: 1250,
                    groupKey: 'participants',
                    groupTitle: 'Participants',
                    itemTitle: '# 1',
                ),
            ],
            totalInMinor: 1250,
        );

        $priceCalculator = $this->createMock(PriceCalculatorInterface::class);
        $priceCalculator
            ->expects(self::once())
            ->method('getReceipt')
            ->willReturn($receipt);

        $fieldValueMapper = FieldValueMappers::core();

        $field = new Field();
        $field->rename('participants');
        $field->relabel('Participants');
        $field->changeType('repeatable_group');
        $field->configure([
            'rowFields' => [
                [
                    'name' => 'name',
                    'label' => 'Name',
                ],
            ],
        ]);

        $step = new Step('step-1');
        $step->addStepField(new StepField($step, $field));

        $form = $this->createConfiguredStub(FormInterface::class, [
            'getSteps' => [$step],
            'getOrderedSteps' => [$step],
        ]);

        $exporter = self::commerceExporter($priceCalculator, $fieldValueMapper, $translator, InMemoryFormPaymentSettings::with($form, new PaymentSettings(PaymentMode::Online, fixedAmount: '10.00')));

        $submission = $this->createConfiguredStub(SubmissionInterface::class, [
            'getDefinition' => FormDefinition::of($form),
            'answeredForm' => $form,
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
            'getReference' => 'R2D4-X7YZ',
        ]);

        $headers = $exporter->buildHeaders($form);
        $rows = $exporter->rowsForSubmission($form, $submission);

        self::assertSame(
            [
                'Submission Date',
                'Reference',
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
        self::assertSame('R2D4-X7YZ', $rows[0]['Reference']);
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

        $fieldValueMapper = FieldValueMappers::core();

        $form = $this->createConfiguredStub(FormInterface::class, [
            'getSteps' => [],
        ]);

        $exporter = self::commerceExporter($priceCalculator, $fieldValueMapper, $translator, InMemoryFormPaymentSettings::with($form, new PaymentSettings(PaymentMode::Online, fixedAmount: '10.00')));

        $submission = $this->createConfiguredStub(SubmissionInterface::class, [
            'getDefinition' => FormDefinition::of($form),
            'answeredForm' => $form,
            'getStatus' => SubmissionStatus::AwaitingPayment,
        ]);

        self::assertSame([], $exporter->rowsForSubmission($form, $submission));
    }

    public function testItAlsoExportsAfterwardPaymentsWhenCompleted(): void
    {
        $translator = $this->createTranslatorStub();

        $priceCalculator = $this->createMock(PriceCalculatorInterface::class);
        $priceCalculator
            ->expects(self::once())
            ->method('getReceipt')
            ->willReturn(new Receipt([], 500));

        $fieldValueMapper = FieldValueMappers::core();

        $form = $this->createConfiguredStub(FormInterface::class, [
            'getSteps' => [],
        ]);

        $exporter = self::commerceExporter($priceCalculator, $fieldValueMapper, $translator, InMemoryFormPaymentSettings::with($form, new PaymentSettings(PaymentMode::Online, fixedAmount: '10.00')));

        $submission = $this->createConfiguredStub(SubmissionInterface::class, [
            'getDefinition' => FormDefinition::of($form),
            'answeredForm' => $form,
            'getStatus' => SubmissionStatus::Completed,
            'getData' => [],
            'getCreatedAt' => new \DateTimeImmutable('2026-04-01 10:00:00'),
            'getUuid' => 'sub-789',
        ]);

        $headers = $exporter->buildHeaders($form);
        $rows = $exporter->rowsForSubmission($form, $submission);

        self::assertSame(
            ['Submission Date', 'Reference', 'Total Paid', 'Total excl. VAT', 'VAT', 'Status', 'Payment status'],
            $headers
        );

        self::assertCount(1, $rows);
        self::assertSame('5,00', $rows[0]['Total Paid']);
    }

    private static function commerceExporter(PriceCalculatorInterface $prices, FieldValueMapper $values, TranslatorInterface $translator, FormPaymentSettingsRepositoryInterface $settings): SubmissionCsvExporter
    {
        return new SubmissionCsvExporter(new \Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts($prices), $values, $translator, new \Yiggle\Hive\Form\Application\Condition\ConditionEvaluator(), new \Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])), payments: PaymentProfiles::of($settings), columns: [
            new PaymentStatusExportColumns(new InMemorySubmissionPayments(), PaymentProfiles::charges($settings), $translator),
        ]);
    }

    private function createTranslatorStub(): TranslatorInterface
    {
        $translator = $this->createStub(TranslatorInterface::class);

        $translator
            ->method('trans')
            ->willReturnCallback(
                static fn (string $id, array $parameters = [], ?string $domain = null): string => match ($id) {
                    'yiggle_hive.submission.csv.date' => 'Submission Date',
                    'yiggle_hive.submission.csv.reference' => 'Reference',
                    'yiggle_hive.submission.csv.total_paid' => 'Total Paid',
                    'yiggle_hive.submission.csv.total_excl_vat' => 'Total excl. VAT',
                    'yiggle_hive.submission.csv.vat' => 'VAT',
                    'yiggle_hive.submission.csv.row_price' => 'Row Price',
                    'yiggle_hive.submission.csv.status' => 'Status',
                    'yiggle_hive.commerce.csv.payment_status' => 'Payment status',
                    'yiggle_hive.submission.status.completed' => 'Completed',
                    default => $id,
                }
            );

        return $translator;
    }
}
