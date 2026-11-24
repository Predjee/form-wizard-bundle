<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Export;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptGroup;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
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

    /**
     * @param iterable<SubmissionExportColumnsInterface> $columns
     */
    public function __construct(
        private PriceCalculatorInterface $priceCalculator,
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
                $label = $field->getLabel() ?: $field->getName();

                /** @var array{rowFields?: array<int, array{name: string, label?: string}>} $config */
                $config = $field->getConfig();

                if ($field->getType() === 'wizard_repeatable_group') {
                    foreach ($config['rowFields'] ?? [] as $rf) {
                        $headers[] = sprintf('%s - %s', $label, $rf['label'] ?? $rf['name']);
                    }

                    if ($hasPayment) {
                        $headers[] = sprintf('%s - %s', $label, $this->trans('submission.csv.row_price'));
                    }
                } else {
                    $headers[] = $label;
                }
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
        $hasPayment = $this->commerce->collectsPayment($wizard);

        $data = $submission->getData();
        $visibility = $this->conditionEvaluator->visibleFields($wizard, $data);
        $data = $visibility->filter($data);

        $allowedRows = $this->matchingRows($filter, $data);
        if ($allowedRows === false) {
            return [];
        }

        /** @var ReceiptGroup[] $grouped */
        $grouped = [];
        $receipt = null;

        if ($hasPayment) {
            $receipt = $this->priceCalculator->getReceipt($wizard, $data);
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
        foreach ($this->columns as $columns) {
            $staticRow = [...$staticRow, ...$columns->cells($wizard, $submission)];
        }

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
                    $label = $field->getLabel() ?: $name;
                    if ($field->getType() === 'wizard_repeatable_group') {
                        foreach ($cfg['rowFields'] ?? [] as $rowField) {
                            $staticRow[sprintf('%s - %s', $label, $rowField['label'] ?? $rowField['name'])] = '';
                        }
                        if ($hasPayment) {
                            $staticRow[sprintf('%s - %s', $label, $this->trans('submission.csv.row_price'))] = '';
                        }
                    } else {
                        $staticRow[$label] = '';
                    }
                    continue;
                }
                $val = $stepData[$name] ?? null;
                $lbl = $field->getLabel() ?: $name;

                if ($field->getType() === 'wizard_repeatable_group' && is_array($val)) {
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
                            $col = sprintf('%s - %s', $lbl, $rf['label'] ?? $rf['name']);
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
                            $rowPrice = 0;

                            foreach ($receiptGroup->items as $item) {
                                if ($item->title === $itemTitle) {
                                    foreach ($item->lines as $line) {
                                        $rowPrice += $line->amountCents;
                                    }
                                    break;
                                }
                            }

                            $nestedRows[$idx][sprintf('%s - %s', $lbl, $this->trans('submission.csv.row_price'))] = new ExportAmount($rowPrice);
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

    public static function formatCell(string|\DateTimeImmutable|ExportAmount $value): string
    {
        return match (true) {
            $value instanceof \DateTimeImmutable => $value->format('d-m-Y H:i'),
            $value instanceof ExportAmount => $value->format(),
            default => $value,
        };
    }

    /**
     * Applies the answer filters. Returns false when the submission does not match, null when every
     * repeatable group row may stay, or the row indexes that match every row filter.
     *
     * @param array<string, mixed> $data visible answers per step
     * @return list<int>|false|null
     */
    private function matchingRows(SubmissionExportFilter $filter, array $data): array|false|null
    {
        $allowed = null;
        foreach ($filter->fields as $field) {
            $set = new ConditionSet('all', [$field->rule]);

            if (! $field->isRowFilter()) {
                /** @var array<string, array<string, mixed>> $data */
                if (! $this->conditionEvaluator->isSatisfied($set, $data)) {
                    return false;
                }
                continue;
            }

            $rows = $data[$field->stepUuid][$field->group] ?? [];
            $matching = [];
            foreach (\is_array($rows) ? array_values($rows) : [] as $index => $row) {
                /** @var array<string, array<string, mixed>> $context */
                $context = [
                    ...$data,
                    ConditionFieldReference::CURRENT_ROW => \is_array($row) ? $row : [],
                ];
                if ($this->conditionEvaluator->isSatisfied($set, $context)) {
                    $matching[] = $index;
                }
            }

            $allowed = $allowed === null ? $matching : array_values(array_intersect($allowed, $matching));
            if ($allowed === []) {
                return false;
            }
        }

        return $allowed;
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
