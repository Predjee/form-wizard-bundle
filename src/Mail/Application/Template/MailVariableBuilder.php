<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Template;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\MailContextProviderInterface;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Turns submitted values into the {{variables}}, {{#lists}} and display values mail templates use.
 *
 * @internal
 */
final readonly class MailVariableBuilder
{
    private const string REPEATABLE_GROUP = 'wizard_repeatable_group';

    private const string TRANSLATION_DOMAIN = 'yiggle_form_wizard';

    /**
     * @param iterable<MailContextProviderInterface> $contextProviders
     */
    public function __construct(
        private FieldValueMapper $fieldValueMapper,
        private TranslatorInterface $translator,
        private CommerceFeature $commerce = new CommerceFeature(true),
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
    public function variables(WizardFormInterface $wizard, WizardSubmissionInterface $submission, array $visibleData, WizardReceiptInterface $receipt): array
    {
        $variables = [];
        foreach ($wizard->getSteps() as $step) {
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

        $currency = $submission->getCurrency();
        $general = [
            'reference' => $submission->getUuid(),
            'date' => $submission->getCreatedAt()->format('d-m-Y'),
            'total' => ! $this->commerce->isEnabled() ? '' : sprintf('%s %s', $currency === 'EUR' ? '€' : $currency, number_format($receipt->getTotalCents() / 100, 2, ',', '.')),
            'form' => $wizard->getTitle(),
        ];
        $aliases = [
            'referentie' => 'reference',
            'datum' => 'date',
            'totaal' => 'total',
            'formulier' => 'form',
        ];
        foreach ($aliases as $alias => $name) {
            $general[$alias] = $general[$name];
        }

        foreach ($this->contextProviders as $provider) {
            $general = [...$general, ...$provider->variables($wizard, $submission)];
        }

        return [...$variables, ...$general];
    }

    /**
     * Rows of each repeatable group, for {{#group}} … {{/group}} blocks.
     *
     * @param array<string, array<string, mixed>> $visibleData
     * @return array<string, list<array<string, string>>>
     */
    public function lists(WizardFormInterface $wizard, array $visibleData): array
    {
        $lists = [];
        foreach ($wizard->getSteps() as $step) {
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
    public function displayValue(WizardField $field, mixed $value): mixed
    {
        return $this->translateValue($this->fieldValueMapper->map($field, $value));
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
