<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptGroup;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

/**
 * @internal Utility service used for exporting submission data.
 */
final readonly class SubmissionCsvExporter
{
    private const string TRANSLATION_DOMAIN = 'yiggle_form_wizard';

    private const string CONTENT_BLOCK = 'content_block';

    private const string REPEATABLE_GROUP = 'wizard_repeatable_group';

    /**
     * @param iterable<SubmissionExportColumnsInterface> $columns
     */
    public function __construct(
        private SubmissionReceipts $receipts,
        private FieldValueMapper $fieldValueMapper,
        private TranslatorInterface $translator,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private string $translationDomain = self::TRANSLATION_DOMAIN,
        private ?FileDownloadUrlGeneratorInterface $downloads = null,
        private CommerceFeature $commerce = new CommerceFeature(true),
        #[AutowireIterator(SubmissionExportColumnsInterface::TAG)]
        private iterable $columns = [],
    ) {
    }

    /**
     * @return list<string>
     */
    public function buildHeaders(WizardFormInterface $wizard): array
    {
        $hasPayment = $this->commerce->collectsPayment($wizard);

        $headers = [
            $this->trans('submission.csv.date'),
            $this->trans('submission.csv.reference_id'),
        ];

        if ($hasPayment) {
            $headers[] = $this->trans('submission.csv.total_paid');
            $headers[] = $this->trans('submission.csv.total_excl_vat');
            $headers[] = $this->trans('submission.csv.vat');
            $headers[] = $this->trans('submission.csv.status');
        }
        foreach ($this->columns as $columns) {
            array_push($headers, ...$columns->headers($wizard));
        }

        foreach ($wizard->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getType() === self::CONTENT_BLOCK) {
                    continue;
                }
                array_push($headers, ...$this->fieldColumns($field, $hasPayment));
            }
        }

        return $headers;
    }

    /**
     * Rows as text, for paid (or payment-free) submissions only.
     *
     * @return array<int, array<string, string>>
     */
    public function rowsForSubmission(WizardFormInterface $wizard, WizardSubmissionInterface $submission): array
    {
        if ($this->commerce->collectsPayment($wizard) && $submission->getStatus() !== SubmissionStatus::Completed) {
            return [];
        }

        return array_map(
            static fn (array $row): array => array_map(self::formatCell(...), $row),
            $this->exportRows($wizard, $submission, new SubmissionExportFilter()),
        );
    }

    /**
     * Rows with typed cells (dates and amounts stay values). Returns no rows when an answer filter does not
     * match; filters on repeatable group fields keep only the matching rows of that group.
     *
     * @return array<int, array<string, string|\DateTimeImmutable|ExportAmount>>
     */
    public function exportRows(WizardFormInterface $wizard, WizardSubmissionInterface $submission, SubmissionExportFilter $filter): array
    {
        return iterator_to_array($this->exportBatch($wizard, [$submission], $filter), false);
    }

    /**
     * The rows of a batch of submissions, in order. Extra columns are looked up once for the whole batch.
     *
     * @param list<WizardSubmissionInterface> $submissions
     *
     * @return \Generator<int, array<string, string|\DateTimeImmutable|ExportAmount>>
     */
    public function exportBatch(WizardFormInterface $wizard, array $submissions, SubmissionExportFilter $filter): \Generator
    {
        $extraCells = [];
        foreach ($this->columns as $columns) {
            foreach ($columns->cells($wizard, $submissions) as $uuid => $cells) {
                $extraCells[$uuid] = [...$extraCells[$uuid] ?? [], ...$cells];
            }
        }

        $storedReceipts = $this->commerce->collectsPayment($wizard) ? $this->receipts->storedOf($submissions) : [];

        foreach ($submissions as $submission) {
            yield from $this->rowsOf($wizard, $submission, $filter, $extraCells[$submission->getUuid()] ?? [], $storedReceipts);
        }
    }

    public static function formatCell(string|\DateTimeImmutable|ExportAmount $value): string
    {
        return match (true) {
            $value instanceof \DateTimeImmutable => $value->format('d-m-Y H:i'),
            $value instanceof ExportAmount => $value->format(),
            default => $value,
        };
    }

    /**
     * @param array<string, string> $extraCells
     * @param array<string, WizardReceiptInterface> $storedReceipts
     *
     * @return array<int, array<string, string|\DateTimeImmutable|ExportAmount>>
     */
    private function rowsOf(WizardFormInterface $wizard, WizardSubmissionInterface $submission, SubmissionExportFilter $filter, array $extraCells, array $storedReceipts): array
    {
        $hasPayment = $this->commerce->collectsPayment($wizard);

        $data = $submission->getData();
        $visibility = $this->conditionEvaluator->visibleFields($wizard, $data);
        $data = $visibility->filter($data);

        $allowedRows = $filter->matchingRows($this->conditionEvaluator, $data);
        if ($allowedRows === false) {
            return [];
        }

        /** @var ReceiptGroup[] $grouped */
        $grouped = [];
        $receipt = null;

        if ($hasPayment) {
            $receipt = $this->receipts->of($submission, $data, $storedReceipts);
            $grouped = $receipt->getGroupedLines();
        }

        $staticRow = [
            $this->trans('submission.csv.date') => $submission->getCreatedAt(),
            $this->trans('submission.csv.reference_id') => $submission->getUuid(),
        ];

        if ($hasPayment && $receipt !== null) {
            $staticRow[$this->trans('submission.csv.total_paid')] = new ExportAmount($receipt->getTotalCents());
            $staticRow[$this->trans('submission.csv.total_excl_vat')] = new ExportAmount($receipt->getSubtotalCents());
            $staticRow[$this->trans('submission.csv.vat')] = new ExportAmount($receipt->getVatCents());
            $staticRow[$this->trans('submission.csv.status')] = $this->trans('submission.status.' . $submission->getStatus()->value);
        }
        $staticRow = [...$staticRow, ...$extraCells];

        /** @var array<int, array<string, string|ExportAmount>> $nestedRows */
        $nestedRows = [];

        foreach ($wizard->getSteps() as $step) {
            /** @var array<string, mixed> $stepData */
            $stepData = $data[$step->getUuid()] ?? [];

            foreach ($step->getStepFields() as $sf) {
                $field = $sf->getField();
                if ($field->getType() === self::CONTENT_BLOCK) {
                    continue;
                }
                $name = $field->getName();

                /** @var array{
                 *   rowFields?: array<int, array{name: string, label?: string, options?: array<int, mixed>}>,
                 *   options?: array<int, mixed>,
                 *   yesLabel?: string,
                 *   noLabel?: string,
                 *   receiptLabelYes?: string,
                 *   receiptLabelNo?: string
                 * } $cfg
                 */
                $cfg = $field->getConfig();

                if (! $visibility->isVisible($step->getUuid(), $name)) {
                    foreach ($this->fieldColumns($field, $hasPayment) as $column) {
                        $staticRow[$column] = '';
                    }
                    continue;
                }
                $val = $stepData[$name] ?? null;
                $lbl = $field->getLabel() ?: $name;

                if ($field->getType() === self::REPEATABLE_GROUP && is_array($val)) {
                    $receiptGroup = null;

                    if ($hasPayment) {
                        foreach ($grouped as $group) {
                            if ($group->key === $name) {
                                $receiptGroup = $group;
                                break;
                            }
                        }
                    }

                    foreach (array_values($val) as $idx => $entry) {
                        $itemTitle = '# ' . ($idx + 1);

                        foreach ($cfg['rowFields'] ?? [] as $rf) {
                            $col = $this->columnName($lbl, $rf['label'] ?? $rf['name']);
                            $options = is_array($rf['options'] ?? null) ? $rf['options'] : [];

                            $nestedRows[$idx][$col] = $this->translateValue(
                                $this->fieldValueMapper->mapFromConfig(
                                    $entry[$rf['name']] ?? null,
                                    $rf,
                                    $options,
                                )
                            );
                        }

                        if ($hasPayment && $receiptGroup !== null) {
                            $column = $this->columnName($lbl, $this->trans('submission.csv.row_price'));
                            $nestedRows[$idx][$column] = new ExportAmount($receiptGroup->itemTotalCents($itemTitle));
                        }
                    }
                } elseif ($field->getType() === 'file_upload') {
                    $staticRow[$lbl] = implode(', ', array_map(
                        fn (FileReference $file): string => trim($file->name . ' ' . ($this->downloads?->generate($submission->getUuid(), $file->id) ?? '')),
                        FileReference::listFrom($val),
                    ));
                } else {
                    $options = is_array($cfg['options'] ?? null) ? $cfg['options'] : [];

                    $staticRow[$lbl] = $this->translateValue(
                        $this->fieldValueMapper->mapFromConfig($val, $cfg, $options)
                    );
                }
            }
        }

        if ($allowedRows !== null) {
            $nestedRows = array_intersect_key($nestedRows, array_flip($allowedRows));
            if ($nestedRows === []) {
                return [];
            }
        }

        return empty($nestedRows)
            ? [$staticRow]
            : array_map(
                static fn (array $row): array => array_merge($staticRow, $row),
                $nestedRows
            );
    }

    /**
     * The export columns of one field: its label, or one column per row field (plus the row price) for a
     * repeatable group.
     *
     * @return list<string>
     */
    private function fieldColumns(WizardField $field, bool $hasPayment): array
    {
        $label = $field->getLabel() ?: $field->getName();
        if ($field->getType() !== self::REPEATABLE_GROUP) {
            return [$label];
        }

        /** @var array{rowFields?: array<int, array{name: string, label?: string}>} $config */
        $config = $field->getConfig();
        $columns = array_map(
            fn (array $rowField): string => $this->columnName($label, $rowField['label'] ?? $rowField['name']),
            array_values($config['rowFields'] ?? []),
        );
        if ($hasPayment) {
            $columns[] = $this->columnName($label, $this->trans('submission.csv.row_price'));
        }

        return $columns;
    }

    private function columnName(string $fieldLabel, string $subLabel): string
    {
        return sprintf('%s - %s', $fieldLabel, $subLabel);
    }

    private function translateValue(mixed $value): string
    {
        if ($value instanceof TranslatableInterface) {
            return $value->trans($this->translator);
        }

        if (is_array($value)) {
            return implode(', ', array_map($this->translateValue(...), $value));
        }

        return (string) $value;
    }

    private function trans(string $id): string
    {
        return $this->translator->trans(
            $this->translationDomain . '.' . $id,
            [],
            $this->translationDomain
        );
    }
}
