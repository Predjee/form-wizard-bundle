<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Template;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Turns submitted values into the {{variables}}, {{#lists}} and display values mail templates use.
 *
 * @internal
 */
final readonly class MailVariableBuilder
{
    private const string REPEATABLE_GROUP = 'repeatable_group';

    private const string TRANSLATION_DOMAIN = 'yiggle_hive';

    private const string REFERENCE = 'reference';

    private const string DATE = 'date';

    private const string FORM = 'form';

    /**
     * @param iterable<MailContextProviderInterface> $contextProviders
     */
    public function __construct(
        private FieldValueMapper $fieldValueMapper,
        private TranslatorInterface $translator,
        #[AutowireIterator(MailContextProviderInterface::TAG)]
        private iterable $contextProviders = [],
    ) {
    }

    /**
     * Field variables use the field name; general variables also have Dutch aliases.
     *
     * @param array<string, array<string, mixed>> $visibleData
     * @return array<string, string>
     */
    public function variables(FormInterface $form, SubmissionInterface $submission, array $visibleData, ReceiptInterface $receipt): array
    {
        $variables = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $stepData = $visibleData[$step->getUuid()] ?? [];
                if (! \is_array($stepData) || ! \array_key_exists($field->getName(), $stepData) || isset($variables[$field->getName()])) {
                    continue;
                }

                if ($field->getType() === self::REPEATABLE_GROUP) {
                    $variables = [...$variables, ...$this->groupVariables($field->getName(), $this->rows($field->getConfig(), $stepData[$field->getName()]))];
                    continue;
                }

                $variables[$field->getName()] = $this->stringify($this->translateValue($this->fieldValueMapper->map($field, $stepData[$field->getName()])));
            }
        }

        $general = [
            self::REFERENCE => $submission->getReference(),
            self::DATE => $submission->getCreatedAt()->format('d-m-Y'),
            self::FORM => $form->getTitle(),
        ];
        $aliases = [
            'referentie' => self::REFERENCE,
            'datum' => self::DATE,
            'formulier' => self::FORM,
        ];
        foreach ($aliases as $alias => $name) {
            $general[$alias] = $general[$name];
        }

        foreach ($this->contextProviders as $provider) {
            $general = [...$general, ...$provider->variables($form, $submission, $receipt)];
        }

        return [...$variables, ...$general];
    }

    /**
     * The general variables the editor's picker offers for the form, in the order it shows them.
     *
     * @return list<string>
     */
    public function generalVariableNames(FormInterface $form): array
    {
        $names = [self::REFERENCE, self::DATE];
        foreach ($this->contextProviders as $provider) {
            array_push($names, ...$provider->variableNames($form));
        }

        return [...$names, self::FORM];
    }

    /**
     * Rows of each repeatable group, for {{#group}} … {{/group}} blocks.
     *
     * @param array<string, array<string, mixed>> $visibleData
     * @return array<string, list<array<string, string>>>
     */
    public function lists(FormInterface $form, array $visibleData): array
    {
        $lists = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getType() === self::REPEATABLE_GROUP && ! isset($lists[$field->getName()])) {
                    $lists[$field->getName()] = $this->rows($field->getConfig(), $visibleData[$step->getUuid()][$field->getName()] ?? []);
                }
            }
        }

        return $lists;
    }

    /**
     * The value as the mail's field overview shows it: mapped and translated, not flattened.
     */
    public function displayValue(Field $field, mixed $value): mixed
    {
        $display = $this->translateValue($this->fieldValueMapper->map($field, $value));

        // A mail template prints the value as is; a date answer comes back as a date.
        return $display instanceof \DateTimeInterface ? $this->stringify($display) : $display;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array<string, string>> per row: "nr" and row field name => display text
     */
    private function rows(array $config, mixed $value): array
    {
        $rowFields = array_values(array_filter(
            \is_array($config['rowFields'] ?? null) ? $config['rowFields'] : [],
            static fn (mixed $rowField): bool => \is_array($rowField) && \is_string($rowField['name'] ?? null),
        ));
        $rows = [];
        foreach (\is_array($value) ? array_values($value) : [] as $index => $entry) {
            $row = [
                'nr' => (string) ($index + 1),
            ];
            foreach ($rowFields as $rowField) {
                $options = \is_array($rowField['options'] ?? null) ? $rowField['options'] : [];
                $row[$rowField['name']] = $this->stringify($this->translateValue(
                    $this->fieldValueMapper->mapFromConfig(\is_array($entry) ? ($entry[$rowField['name']] ?? null) : null, $rowField, $options),
                ));
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * {{group}} = one line per row, {{group.count}} = number of rows, {{group.field}} = field of all rows.
     *
     * @param list<array<string, string>> $rows
     * @return array<string, string>
     */
    private function groupVariables(string $name, array $rows): array
    {
        $lines = array_map(static function (array $row): string {
            $nr = $row['nr'];
            unset($row['nr']);

            return $nr . '. ' . implode(', ', array_filter($row, static fn (string $part): bool => trim($part) !== ''));
        }, $rows);
        $variables = [
            $name => implode("\n", $lines),
            $name . '.count' => (string) \count($rows),
        ];
        foreach (array_keys($rows[0] ?? []) as $rowField) {
            if ($rowField !== 'nr') {
                $variables[$name . '.' . $rowField] = implode(', ', array_filter(array_column($rows, $rowField), static fn (string $part): bool => trim($part) !== ''));
            }
        }

        return $variables;
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            \is_array($value) && \array_key_exists('value', $value) => $this->stringify($value['value']),
            \is_array($value) => implode(', ', array_filter(array_map($this->stringify(...), $value), static fn (string $part): bool => $part !== '')),
            \is_bool($value) => $value ? $this->trans('mail.yes') : $this->trans('mail.no'),
            \is_scalar($value) => (string) $value,
            $value instanceof \DateTimeInterface => $value->format('d-m-Y'),
            default => '',
        };
    }

    private function translateValue(mixed $value): mixed
    {
        if ($value instanceof TranslatableInterface) {
            return $value->trans($this->translator);
        }

        if (\is_array($value)) {
            return array_map(function (mixed $v): mixed {
                if (\is_array($v) && \array_key_exists('value', $v)) {
                    $v['value'] = $this->translateValue($v['value']);

                    return $v;
                }

                return $this->translateValue($v);
            }, $value);
        }

        return $value;
    }

    private function trans(string $id): string
    {
        return $this->translator->trans(self::TRANSLATION_DOMAIN . '.' . $id, [], self::TRANSLATION_DOMAIN);
    }
}
