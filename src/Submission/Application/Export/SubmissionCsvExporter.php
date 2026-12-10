<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Condition\VisibilityMap;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptGroup;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;

/**
 * The submissions of a form as export rows: headers, one row per submission or per row of its repeatable groups,
 * the extra columns of other contexts, and the amounts when the form costs money.
 *
 * @internal
 */
final readonly class SubmissionCsvExporter
{
    private const string TRANSLATION_DOMAIN = 'yiggle_hive';

    private ExportFieldCells $fieldCells;

    /**
     * @param iterable<SubmissionExportColumnsInterface> $columns
     */
    public function __construct(
        private SubmissionReceipts $receipts,
        FieldValueMapper $fieldValueMapper,
        private TranslatorInterface $translator,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private WizardFieldTypeRegistryInterface $fieldTypes,
        private string $translationDomain = self::TRANSLATION_DOMAIN,
        ?FileDownloadUrlGeneratorInterface $downloads = null,
        private CommerceFeature $commerce = new CommerceFeature(true),
        #[AutowireIterator(SubmissionExportColumnsInterface::TAG)]
        private iterable $columns = [],
    ) {
        $this->fieldCells = new ExportFieldCells($fieldValueMapper, $translator, $this->trans(...), $downloads);
    }

    /**
     * @return list<string>
     */
    public function buildHeaders(WizardFormInterface $wizard): array
    {
        $headers = [
            $this->trans('submission.csv.date'),
            $this->trans('submission.csv.reference_id'),
        ];

        if ($this->commerce->costsMoney($wizard)) {
            $headers[] = $this->totalHeader($wizard);
            $headers[] = $this->trans('submission.csv.total_excl_vat');
            $headers[] = $this->trans('submission.csv.vat');
        }
        if ($this->commerce->collectsPayment($wizard)) {
            $headers[] = $this->trans('submission.csv.status');
        }
        foreach ($this->columns as $columns) {
            array_push($headers, ...$columns->headers($wizard));
        }

        foreach ($wizard->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($this->fieldTypes->takesAnswers($field->getType())) {
                    array_push($headers, ...$this->fieldCells->columns($field, $this->commerce->costsMoney($wizard)));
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

        $storedReceipts = $this->commerce->costsMoney($wizard) ? $this->receipts->storedOf($submissions) : [];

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
     * The rows of one submission: one row of its answers, or one per row of its repeatable groups with the answers
     * repeated on each.
     *
     * @param array<string, string> $extraCells
     * @param array<string, WizardReceiptInterface> $storedReceipts
     *
     * @return array<int, array<string, string|\DateTimeImmutable|ExportAmount>>
     */
    private function rowsOf(WizardFormInterface $wizard, WizardSubmissionInterface $submission, SubmissionExportFilter $filter, array $extraCells, array $storedReceipts): array
    {
        $costsMoney = $this->commerce->costsMoney($wizard);
        $visibility = $this->conditionEvaluator->visibleFields($wizard, $submission->getData());
        $data = $visibility->filter($submission->getData());

        $allowedRows = $filter->matchingRows($this->conditionEvaluator, $data);
        if ($allowedRows === false) {
            return [];
        }

        $receipt = $costsMoney ? $this->receipts->of($submission, $data, $storedReceipts) : null;
        [$answers, $groupRows] = $this->answerCells($wizard, $submission, $visibility, $data, $receipt, $costsMoney);
        $row = [...$this->summaryCells($wizard, $submission, $receipt), ...$extraCells, ...$answers];

        if ($allowedRows !== null) {
            $groupRows = array_intersect_key($groupRows, array_flip($allowedRows));
            if ($groupRows === []) {
                return [];
            }
        }

        return $groupRows === []
            ? [$row]
            : array_map(static fn (array $groupRow): array => array_merge($row, $groupRow), $groupRows);
    }

    /**
     * The answer cells of one submission, and the cells of each repeated row apart.
     *
     * @param array<string, mixed> $data the visible answers by step
     *
     * @return array{array<string, string|\DateTimeImmutable|ExportAmount>, array<int, array<string, string|ExportAmount>>}
     */
    private function answerCells(WizardFormInterface $wizard, WizardSubmissionInterface $submission, VisibilityMap $visibility, array $data, ?WizardReceiptInterface $receipt, bool $costsMoney): array
    {
        $cells = [];
        $groupRows = [];
        foreach ($wizard->getSteps() as $step) {
            $stepData = $data[$step->getUuid()] ?? [];
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if (! $this->fieldTypes->takesAnswers($field->getType())) {
                    continue;
                }
                if (! $visibility->isVisible($step->getUuid(), $field->getName())) {
                    $cells = [...$cells, ...$this->fieldCells->hidden($field, $costsMoney)];
                    continue;
                }

                $value = \is_array($stepData) ? $stepData[$field->getName()] ?? null : null;
                if (ExportFieldCells::isGroupAnswer($field, $value)) {
                    /** @var array<mixed> $value */
                    $groupRows = array_replace_recursive($groupRows, $this->fieldCells->groupRows($field, $value, $receipt === null ? null : self::group($receipt, $field->getName())));
                } else {
                    $cells = [...$cells, ...$this->fieldCells->answer($field, $value, $submission)];
                }
            }
        }

        return [$cells, $groupRows];
    }

    /**
     * When it was sent, its reference, and with prices the amounts and, when paid online, the status.
     *
     * @return array<string, string|\DateTimeImmutable|ExportAmount>
     */
    private function summaryCells(WizardFormInterface $wizard, WizardSubmissionInterface $submission, ?WizardReceiptInterface $receipt): array
    {
        $cells = [
            $this->trans('submission.csv.date') => $submission->getCreatedAt(),
            $this->trans('submission.csv.reference_id') => $submission->getUuid(),
        ];
        if ($receipt !== null) {
            $cells[$this->totalHeader($wizard)] = new ExportAmount($receipt->getTotalCents());
            $cells[$this->trans('submission.csv.total_excl_vat')] = new ExportAmount($receipt->getSubtotalCents());
            $cells[$this->trans('submission.csv.vat')] = new ExportAmount($receipt->getVatCents());
        }
        if ($this->commerce->collectsPayment($wizard)) {
            $cells[$this->trans('submission.csv.status')] = $this->trans('submission.status.' . $submission->getStatus()->value);
        }

        return $cells;
    }

    private static function group(WizardReceiptInterface $receipt, string $key): ?ReceiptGroup
    {
        foreach ($receipt->getGroupedLines() as $group) {
            if ($group->key === $key) {
                return $group;
            }
        }

        return null;
    }

    private function trans(string $id): string
    {
        return $this->translator->trans(
            $this->translationDomain . '.' . $id,
            [],
            $this->translationDomain
        );
    }

    /**
     * Paid online, the total is what was paid; paid in cash or by transfer, it is what is owed.
     */
    private function totalHeader(WizardFormInterface $wizard): string
    {
        return $this->trans($this->commerce->collectsPayment($wizard) ? 'submission.csv.total_paid' : 'submission.csv.total');
    }
}
