<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Definition\FieldDefinition;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptGroup;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Answer\Answer;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\Hive\Upload\Domain\Model\FileReference;

/**
 * The export columns of one question and the cells of one answer: a single column for most questions, one column
 * per row field (plus the row price) for a repeatable group, whose rows become rows of the export.
 *
 * @internal
 */
final readonly class ExportFieldCells
{
    private const string REPEATABLE_GROUP = 'wizard_repeatable_group';

    private const string FILE_UPLOAD = 'file_upload';

    /**
     * @param \Closure(string): string $trans translates a key of the export's translation domain
     */
    public function __construct(
        private FieldValueMapper $fieldValueMapper,
        private TranslatorInterface $translator,
        private \Closure $trans,
        private ?FileDownloadUrlGeneratorInterface $downloads = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public function columns(FieldDefinition $field, bool $costsMoney): array
    {
        $label = self::label($field);
        if ($field->type !== self::REPEATABLE_GROUP) {
            return [$label];
        }

        $columns = array_map(
            fn (array $rowField): string => self::columnName($label, $rowField['label'] ?? $rowField['name']),
            self::rowFields($field),
        );
        if ($costsMoney) {
            $columns[] = $this->rowPriceColumn($label);
        }

        return $columns;
    }

    /**
     * Empty cells for a question the visitor never saw, so every row keeps the same columns.
     *
     * @return array<string, string>
     */
    public function hidden(FieldDefinition $column, bool $costsMoney): array
    {
        return array_fill_keys($this->columns($column, $costsMoney), '');
    }

    /**
     * The cells of a single answer, for every question but a repeatable group: under the export's column, read against
     * the question as the person saw it.
     *
     * @return array<string, string>
     */
    public function answer(FieldDefinition $column, Answer $answer, SubmissionInterface $submission): array
    {
        if ($answer->field->type === self::FILE_UPLOAD) {
            return [
                self::label($column) => implode(', ', array_map(
                    fn (FileReference $file): string => trim($file->name . ' ' . ($this->downloads?->generate($submission->getUuid(), $file->id) ?? '')),
                    FileReference::listFrom($answer->value),
                )),
            ];
        }

        return [
            self::label($column) => $this->text($this->fieldValueMapper->mapAnswer($answer)),
        ];
    }

    public static function isGroupAnswer(Answer $answer): bool
    {
        return $answer->field->type === self::REPEATABLE_GROUP && \is_array($answer->value);
    }

    /**
     * The cells of every row of a repeatable group, by row index, with the row price when the form costs money. The
     * columns are the export's row fields; a value is read with the row field the person saw when it still had it.
     *
     * @param array<mixed> $rows
     *
     * @return array<int, array<string, string|ExportAmount>>
     */
    public function groupRows(FieldDefinition $column, FieldDefinition $answered, array $rows, ?ReceiptGroup $prices, Currency $currency): array
    {
        $label = self::label($column);
        $answeredRowFields = array_column(self::rowFields($answered), null, 'name');
        $cells = [];
        foreach (array_values($rows) as $index => $row) {
            foreach (self::rowFields($column) as $rowField) {
                $seen = $answeredRowFields[$rowField['name']] ?? $rowField;
                $options = \is_array($seen['options'] ?? null) ? $seen['options'] : [];
                $cells[$index][self::columnName($label, $rowField['label'] ?? $rowField['name'])] = $this->text(
                    $this->fieldValueMapper->mapFromConfig(\is_array($row) ? $row[$rowField['name']] ?? null : null, $seen, $options),
                );
            }
            if ($prices !== null) {
                $cells[$index][$this->rowPriceColumn($label)] = new ExportAmount($prices->itemTotalCents('# ' . ($index + 1)), $currency);
            }
        }

        return $cells;
    }

    private function rowPriceColumn(string $label): string
    {
        return self::columnName($label, ($this->trans)('submission.csv.row_price'));
    }

    private function text(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('d-m-Y');
        }
        if ($value instanceof TranslatableInterface) {
            return $value->trans($this->translator);
        }
        if (\is_array($value)) {
            return implode(', ', array_map($this->text(...), $value));
        }

        return (string) $value;
    }

    /**
     * @return list<array{name: string, label?: string, options?: array<int, mixed>}>
     */
    private static function rowFields(FieldDefinition $field): array
    {
        /** @var array{rowFields?: array<int, array{name: string, label?: string, options?: array<int, mixed>}>} $config */
        $config = $field->config;

        return array_values($config['rowFields'] ?? []);
    }

    private static function label(FieldDefinition $field): string
    {
        return $field->label ?: $field->name;
    }

    private static function columnName(string $fieldLabel, string $subLabel): string
    {
        return \sprintf('%s - %s', $fieldLabel, $subLabel);
    }
}
