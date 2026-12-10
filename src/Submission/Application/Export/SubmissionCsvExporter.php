<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Condition\VisibilityMap;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptGroup;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\Hive\Submission\Domain\Answer\Answers;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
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
        private FieldTypeRegistryInterface $fieldTypes,
        private string $translationDomain = self::TRANSLATION_DOMAIN,
        ?FileDownloadUrlGeneratorInterface $downloads = null,
        private FormPaymentProfileInterface $payments = new NoPaymentProfile(),
        #[AutowireIterator(SubmissionExportColumnsInterface::TAG)]
        private iterable $columns = [],
    ) {
        $this->fieldCells = new ExportFieldCells($fieldValueMapper, $translator, $this->trans(...), $downloads);
    }

    /**
     * The questions of the form now and of the definitions the exported submissions were answered against.
     *
     * @param list<FormDefinition> $answeredAgainst newest first
     */
    public function questions(FormInterface $wizard, array $answeredAgainst): ExportQuestions
    {
        return ExportQuestions::of([FormDefinition::of($wizard), ...$answeredAgainst], $this->fieldTypes->takesAnswers(...));
    }

    /**
     * @return list<string>
     */
    public function buildHeaders(FormInterface $wizard, ?ExportQuestions $questions = null): array
    {
        $headers = [
            $this->trans('submission.csv.date'),
            $this->trans('submission.csv.reference_id'),
        ];

        if ($this->payments->costsMoney($wizard)) {
            $headers[] = $this->totalHeader($wizard);
            $headers[] = $this->trans('submission.csv.total_excl_vat');
            $headers[] = $this->trans('submission.csv.vat');
        }
        if ($this->payments->collectsPayment($wizard)) {
            $headers[] = $this->trans('submission.csv.status');
        }
        foreach ($this->columns as $columns) {
            array_push($headers, ...$columns->headers($wizard));
        }

        foreach (($questions ?? $this->questions($wizard, []))->all() as [, $field]) {
            array_push($headers, ...$this->fieldCells->columns($field, $this->payments->costsMoney($wizard)));
        }

        return $headers;
    }

    /**
     * Rows as text, for paid (or payment-free) submissions only.
     *
     * @return array<int, array<string, string>>
     */
    public function rowsForSubmission(FormInterface $wizard, SubmissionInterface $submission): array
    {
        if ($this->payments->collectsPayment($wizard) && $submission->getStatus() !== SubmissionStatus::Completed) {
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
    public function exportRows(FormInterface $wizard, SubmissionInterface $submission, SubmissionExportFilter $filter): array
    {
        return iterator_to_array($this->exportBatch($wizard, [$submission], $filter, $this->questions($wizard, [$submission->getDefinition()])), false);
    }

    /**
     * The rows of a batch of submissions, in order. Extra columns are looked up once for the whole batch.
     *
     * @param list<SubmissionInterface> $submissions
     *
     * @return \Generator<int, array<string, string|\DateTimeImmutable|ExportAmount>>
     */
    public function exportBatch(FormInterface $wizard, array $submissions, SubmissionExportFilter $filter, ExportQuestions $questions): \Generator
    {
        $extraCells = [];
        foreach ($this->columns as $columns) {
            foreach ($columns->cells($wizard, $submissions) as $uuid => $cells) {
                $extraCells[$uuid] = [...$extraCells[$uuid] ?? [], ...$cells];
            }
        }

        $storedReceipts = $this->payments->costsMoney($wizard) ? $this->receipts->storedOf($submissions) : [];

        foreach ($submissions as $submission) {
            yield from $this->rowsOf($wizard, $submission, $filter, $questions, $extraCells[$submission->getUuid()] ?? [], $storedReceipts);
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
     * @param array<string, ReceiptInterface> $storedReceipts
     *
     * @return array<int, array<string, string|\DateTimeImmutable|ExportAmount>>
     */
    private function rowsOf(FormInterface $wizard, SubmissionInterface $submission, SubmissionExportFilter $filter, ExportQuestions $questions, array $extraCells, array $storedReceipts): array
    {
        $costsMoney = $this->payments->costsMoney($wizard);
        $visibility = $this->conditionEvaluator->visibleFields($submission->answeredForm($wizard), $submission->getData());
        $data = $visibility->filter($submission->getData());

        $allowedRows = $filter->matchingRows($this->conditionEvaluator, $data);
        if ($allowedRows === false) {
            return [];
        }

        $receipt = $costsMoney ? $this->receipts->of($submission, $data, $storedReceipts) : null;
        [$answers, $groupRows] = $this->answerCells($questions, $submission, $visibility, $data, $receipt, $costsMoney);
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
     * The answer cells of one submission under the export's columns, and the cells of each repeated row apart. A
     * question the submission's definition lacks, or one the person never saw, stays empty.
     *
     * @param array<string, mixed> $data the visible answers by step
     *
     * @return array{array<string, string|\DateTimeImmutable|ExportAmount>, array<int, array<string, string|ExportAmount>>}
     */
    private function answerCells(ExportQuestions $questions, SubmissionInterface $submission, VisibilityMap $visibility, array $data, ?ReceiptInterface $receipt, bool $costsMoney): array
    {
        $answers = [];
        foreach (Answers::of($submission->getDefinition(), $data, $this->fieldTypes->takesAnswers(...)) as $answer) {
            $answers[$answer->field->uuid] = $answer;
        }

        $cells = [];
        $groupRows = [];
        foreach ($questions->all() as [, $column]) {
            $answer = $answers[$column->uuid] ?? null;
            if ($answer === null || ! $visibility->isVisible($answer->stepUuid, $answer->field->name)) {
                $cells = [...$cells, ...$this->fieldCells->hidden($column, $costsMoney)];
                continue;
            }

            if (ExportFieldCells::isGroupAnswer($answer)) {
                /** @var array<mixed> $rows */
                $rows = $answer->value;
                $groupRows = array_replace_recursive($groupRows, $this->fieldCells->groupRows($column, $answer->field, $rows, $receipt === null ? null : self::group($receipt, $answer->field->name), Currency::of($receipt?->getCurrency() ?? $submission->getCurrency())));
            } else {
                $cells = [...$cells, ...$this->fieldCells->answer($column, $answer, $submission)];
            }
        }

        return [$cells, $groupRows];
    }

    /**
     * When it was sent, its reference, and with prices the amounts and, when paid online, the status.
     *
     * @return array<string, string|\DateTimeImmutable|ExportAmount>
     */
    private function summaryCells(FormInterface $wizard, SubmissionInterface $submission, ?ReceiptInterface $receipt): array
    {
        $cells = [
            $this->trans('submission.csv.date') => $submission->getCreatedAt(),
            $this->trans('submission.csv.reference_id') => $submission->getUuid(),
        ];
        if ($receipt !== null) {
            $currency = Currency::of($receipt->getCurrency());
            $cells[$this->totalHeader($wizard)] = new ExportAmount($receipt->getTotalCents(), $currency);
            $cells[$this->trans('submission.csv.total_excl_vat')] = new ExportAmount($receipt->getSubtotalCents(), $currency);
            $cells[$this->trans('submission.csv.vat')] = new ExportAmount($receipt->getVatCents(), $currency);
        }
        if ($this->payments->collectsPayment($wizard)) {
            $cells[$this->trans('submission.csv.status')] = $this->trans('submission.status.' . $submission->getStatus()->value);
        }

        return $cells;
    }

    private static function group(ReceiptInterface $receipt, string $key): ?ReceiptGroup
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
    private function totalHeader(FormInterface $wizard): string
    {
        return $this->trans($this->payments->collectsPayment($wizard) ? 'submission.csv.total_paid' : 'submission.csv.total');
    }
}
