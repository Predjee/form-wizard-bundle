<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Export;

use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;
use Yiggle\Hive\Tests\Support\Submission\FieldValueMappers;

/**
 * Every row of a repeatable group becomes a row of the export, with the other answers repeated on it and the price
 * of that row next to its answers.
 */
final class RepeatableGroupExportTest extends TestCase
{
    public function testEveryGroupRowIsAnExportRowWithItsPrice(): void
    {
        $form = new Form('form');
        $step = new Step('step');
        $form->addStep($step);
        self::field($step, 'team', 'Team', 'text', [], 0);
        self::field($step, 'people', 'People', 'repeatable_group', [
            'rowFields' => [[
                'name' => 'name',
                'label' => 'Name',
                'type' => 'text',
            ], [
                'name' => 'age',
                'label' => 'Age',
                'type' => 'text',
            ]],
        ], 1);
        $submission = new Submission($form, 'submission');
        $submission->recordAnswers([
            'step' => [
                'team' => 'Blue',
                'people' => [[
                    'name' => 'Ann',
                    'age' => '30',
                ], [
                    'name' => 'Bo',
                    'age' => '8',
                ]],
            ],
        ], SearchText::none(), AnswerKeys::none());
        $submission->complete();

        $exporter = $this->exporter($form, new Receipt([
            new ReceiptLine('Adult', 1500, groupKey: 'people', groupTitle: 'People', itemTitle: '# 1'),
            new ReceiptLine('Child', 500, groupKey: 'people', groupTitle: 'People', itemTitle: '# 2'),
        ], 2000, 'EUR'));

        self::assertSame(['date', 'reference', 'total', 'total_excl_vat', 'vat', 'Team', 'People - Name', 'People - Age', 'People - row_price'], $exporter->buildHeaders($form));
        $rows = $exporter->rowsForSubmission($form, $submission);
        self::assertSame([
            ['Blue', 'Ann', '30', '15,00'],
            ['Blue', 'Bo', '8', '5,00'],
        ], array_map(static fn (array $row): array => [$row['Team'], $row['People - Name'], $row['People - Age'], $row['People - row_price']], $rows));
        self::assertSame(['20,00', '20,00'], array_column($rows, 'total'));
    }

    private function exporter(Form $form, Receipt $receipt): SubmissionCsvExporter
    {
        $settings = InMemoryFormPaymentSettings::with($form, new PaymentSettings(fixedAmount: '1.00'));
        $prices = $this->createStub(PriceCalculatorInterface::class);
        $prices->method('getReceipt')->willReturn($receipt);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => str_replace('yiggle_hive.submission.csv.', '', $id));

        return new SubmissionCsvExporter(new SubmissionReceipts($prices), FieldValueMappers::core(), $translator, new ConditionEvaluator(), new \Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])), payments: PaymentProfiles::of($settings));
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function field(Step $step, string $name, string $label, string $type, array $config, int $position): void
    {
        $field = new Field($name);
        $field->rename($name);
        $field->relabel($label);
        $field->changeType($type);
        $field->configure($config);
        $link = new StepField($step, $field);
        $link->placeAt($position);
        $step->addStepField($link);
    }
}
