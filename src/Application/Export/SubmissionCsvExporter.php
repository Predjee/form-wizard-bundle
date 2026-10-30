<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Export;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\FileDownloadUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Application\Service\FieldValueMapperInterface;
use Yiggle\FormWizardBundle\Application\Service\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Model\File\FileReference;
use Yiggle\FormWizardBundle\Domain\Model\ReceiptGroup;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

/**
 * @internal Utility service used for exporting submission data.
 */
final readonly class SubmissionCsvExporter
{
    private const string TRANSLATION_DOMAIN = 'yiggle_form_wizard';

    private const string CONTENT_BLOCK = 'content_block';

    public function __construct(
        private PriceCalculatorInterface $priceCalculator,
        private FieldValueMapperInterface $fieldValueMapper,
        private TranslatorInterface $translator,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private string $translationDomain = self::TRANSLATION_DOMAIN,
        private ?FileDownloadUrlGeneratorInterface $downloads = null,
    ) {
    }

    /**
     * @return string[]
     */
    public function buildHeaders(WizardFormInterface $wizard): array
    {
        $hasPayment = $wizard->getPaymentMode() !== PaymentMode::None;

        $headers = [
            $this->trans('export.date'),
            $this->trans('export.reference_id'),
        ];

        if ($hasPayment) {
            $headers[] = $this->trans('export.total_paid');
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
                        $headers[] = sprintf('%s - %s', $label, $this->trans('export.row_price'));
                    }
                } else {
                    $headers[] = $label;
                }
            }
        }

        return $headers;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function rowsForSubmission(WizardFormInterface $wizard, WizardSubmissionInterface $submission): array
    {
        $hasPayment = $wizard->getPaymentMode() !== PaymentMode::None;

        if ($hasPayment && $submission->getStatus() !== PaymentStatus::Completed) {
            return [];
        }

        $data = $submission->getData();
        $visibility = $this->conditionEvaluator->visibleFields($wizard, $data);
        $data = $visibility->filter($data);

        /** @var ReceiptGroup[] $grouped */
        $grouped = [];
        $receipt = null;

        if ($hasPayment) {
            $receipt = $this->priceCalculator->getReceipt($wizard, $data);
            $grouped = $receipt->getGroupedLines();
        }

        $staticRow = [
            $this->trans('export.date') => $submission->getCreatedAt()->format('d-m-Y H:i'),
            $this->trans('export.reference_id') => $submission->getUuid(),
        ];

        if ($hasPayment && $receipt !== null) {
            $staticRow[$this->trans('export.total_paid')] = number_format(
                $receipt->getTotalCents() / 100,
                2,
                ',',
                '.'
            );
        }

        /** @var array<int, array<string, string>> $nestedRows */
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
                            $staticRow[sprintf('%s - %s', $label, $this->trans('export.row_price'))] = '';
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

                            $nestedRows[$idx][sprintf('%s - %s', $lbl, $this->trans('export.row_price'))] =
                                number_format($rowPrice / 100, 2, ',', '.');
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

        return empty($nestedRows)
            ? [$staticRow]
            : array_map(
                static fn (array $row): array => array_merge($staticRow, $row),
                $nestedRows
            );
    }

    private function translateValue(mixed $value): string
    {
        if (is_string($value) && str_starts_with($value, '__trans__:')) {
            return $this->trans(substr($value, strlen('__trans__:')));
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
