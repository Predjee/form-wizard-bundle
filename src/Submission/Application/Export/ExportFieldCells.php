<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Export;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptGroup;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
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
    public const string CONTENT_BLOCK = 'content_block';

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

    public static function isExported(WizardField $field): bool
    {
        return $field->getType() !== self::CONTENT_BLOCK;
    }

    /**
     * @return list<string>
     */
    public function columns(WizardField $field, bool $costsMoney): array
    {
        $label = self::label($field);
        if ($field->getType() !== self::REPEATABLE_GROUP) {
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
    public function hidden(WizardField $field, bool $costsMoney): array
    {
        return array_fill_keys($this->columns($field, $costsMoney), '');
    }

    /**
     * The cells of a single answer, for every question but a repeatable group.
     *
     * @return array<string, string>
     */
    public function answer(WizardField $field, mixed $value, WizardSubmissionInterface $submission): array
    {
        if ($field->getType() === self::FILE_UPLOAD) {
            return [
                self::label($field) => implode(', ', array_map(
                    fn (FileReference $file): string => trim($file->name . ' ' . ($this->downloads?->generate($submission->getUuid(), $file->id) ?? '')),
                    FileReference::listFrom($value),
                )),
            ];
        }

        return [
            self::label($field) => $this->text($this->fieldValueMapper->map($field, $value)),
        ];
    }

    public static function isGroupAnswer(WizardField $field, mixed $value): bool
    {
        return $field->getType() === self::REPEATABLE_GROUP && \is_array($value);
    }

    /**
     * The cells of every row of a repeatable group, by row index, with the row price when the form costs money.
     *
     * @param array<mixed> $rows
     *
     * @return array<int, array<string, string|ExportAmount>>
     */
    public function groupRows(WizardField $field, array $rows, ?ReceiptGroup $prices): array
    {
        $label = self::label($field);
        $cells = [];
        foreach (array_values($rows) as $index => $row) {
            foreach (self::rowFields($field) as $rowField) {
                $options = \is_array($rowField['options'] ?? null) ? $rowField['options'] : [];
                $cells[$index][self::columnName($label, $rowField['label'] ?? $rowField['name'])] = $this->text(
                    $this->fieldValueMapper->mapFromConfig(\is_array($row) ? $row[$rowField['name']] ?? null : null, $rowField, $options),
                );
            }
            if ($prices !== null) {
                $cells[$index][$this->rowPriceColumn($label)] = new ExportAmount($prices->itemTotalCents('# ' . ($index + 1)));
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
    private static function rowFields(WizardField $field): array
    {
        /** @var array{rowFields?: array<int, array{name: string, label?: string, options?: array<int, mixed>}>} $config */
        $config = $field->getConfig();

        return array_values($config['rowFields'] ?? []);
    }

    private static function label(WizardField $field): string
    {
        return $field->getLabel() ?: $field->getName();
    }

    private static function columnName(string $fieldLabel, string $subLabel): string
    {
        return \sprintf('%s - %s', $fieldLabel, $subLabel);
    }
}
