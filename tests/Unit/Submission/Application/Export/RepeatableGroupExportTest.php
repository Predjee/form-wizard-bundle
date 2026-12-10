<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Export;

use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceipt;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Commerce\PaymentProfiles;

/**
 * Every row of a repeatable group becomes a row of the export, with the other answers repeated on it and the price
 * of that row next to its answers.
 */
final class RepeatableGroupExportTest extends TestCase
{
    public function testEveryGroupRowIsAnExportRowWithItsPrice(): void
    {
        $form = new WizardForm('form');
        $step = new WizardStep('step');
        $form->addStep($step);
        self::field($step, 'team', 'Team', 'text', [], 0);
        self::field($step, 'people', 'People', 'wizard_repeatable_group', [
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
        $submission = new WizardSubmission('submission');
        $submission->setForm($form);
        $submission->setStatus(SubmissionStatus::Completed);
        $submission->setData([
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
        ]);

        $exporter = $this->exporter($form, new WizardReceipt([
            new ReceiptLine('Adult', 1500, groupKey: 'people', groupTitle: 'People', itemTitle: '# 1'),
            new ReceiptLine('Child', 500, groupKey: 'people', groupTitle: 'People', itemTitle: '# 2'),
        ], 2000, 'EUR'));

        self::assertSame(['date', 'reference_id', 'total', 'total_excl_vat', 'vat', 'Team', 'People - Name', 'People - Age', 'People - row_price'], $exporter->buildHeaders($form));
        $rows = $exporter->rowsForSubmission($form, $submission);
        self::assertSame([
            ['Blue', 'Ann', '30', '15,00'],
            ['Blue', 'Bo', '8', '5,00'],
        ], array_map(static fn (array $row): array => [$row['Team'], $row['People - Name'], $row['People - Age'], $row['People - row_price']], $rows));
        self::assertSame(['20,00', '20,00'], array_column($rows, 'total'));
    }

    private function exporter(WizardForm $form, WizardReceipt $receipt): SubmissionCsvExporter
    {
        $settings = InMemoryFormPaymentSettings::with($form, new PaymentSettings(fixedAmount: '1.00'));
        $prices = $this->createStub(PriceCalculatorInterface::class);
        $prices->method('getReceipt')->willReturn($receipt);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => str_replace('yiggle_hive.submission.csv.', '', $id));

        return new SubmissionCsvExporter(new SubmissionReceipts($prices), new FieldValueMapper(), $translator, new ConditionEvaluator(), new \Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])), commerce: new CommerceFeature(true, PaymentProfiles::of($settings)));
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function field(WizardStep $step, string $name, string $label, string $type, array $config, int $position): void
    {
        $field = new WizardField($name);
        $field->setName($name);
        $field->setLabel($label);
        $field->setType($type);
        $field->setConfig($config);
        $link = new WizardStepField($step, $field);
        $link->setPosition($position);
        $step->addStepField($link);
    }
}
