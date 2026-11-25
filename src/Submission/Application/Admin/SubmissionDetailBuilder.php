<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Everything an editor needs to handle one submission: the answers by label, the receipt and what happened when.
 *
 * @internal
 */
final readonly class SubmissionDetailBuilder
{
    private const string DOMAIN = 'admin';

    /**
     * @param iterable<SubmissionDetailContributorInterface> $contributors
     */
    public function __construct(
        private FieldValueMapper $values,
        private PriceCalculatorInterface $prices,
        private ConditionEvaluatorInterface $conditions,
        private WizardFieldTypeRegistryInterface $fieldTypes,
        private TranslatorInterface $translator,
        #[AutowireIterator(SubmissionDetailContributorInterface::TAG)]
        private iterable $contributors = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(WizardSubmissionInterface $submission, string $locale): array
    {
        $form = $submission->getForm();
        $data = $submission->getData();
        $visible = $this->conditions->visibleFields($form, $data)->filter($data);

        $steps = [];
        foreach ($form->getOrderedSteps() as $step) {
            $answers = [];
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($this->fieldTypes->has($field->getType()) && $this->fieldTypes->get($field->getType()) instanceof DisplayOnlyFieldTypeInterface) {
                    continue;
                }
                $value = $visible[$step->getUuid()][$field->getName()] ?? null;
                $answers[] = [
                    'label' => $field->getLabel() ?: $field->getName(),
                    'value' => $this->display($this->values->map($field, $value), $locale),
                ];
            }
            if ($answers !== []) {
                $steps[] = [
                    'title' => $step->getTitle(),
                    'answers' => $answers,
                ];
            }
        }

        $receipt = $this->prices->getReceipt($form, $visible);

        return [
            'id' => $submission->getUuid(),
            'handled' => $submission->getHandledAt() !== null,
            'internalNote' => $submission->getInternalNote(),
            'overview' => [
                'reference' => $submission->getUuid(),
                'status' => $this->translator->trans('yiggle_form_wizard.submission.status.' . $submission->getStatus()->value, [], 'yiggle_form_wizard', $locale),
                ...$this->contributedOverview($submission, $locale),
                'steps' => $steps,
                'receipt' => $receipt->isEmpty() ? null : [
                    'lines' => array_map(fn (\Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine $line): array => [
                        'label' => trim(($line->itemTitle !== null ? $line->itemTitle . ' – ' : '') . $line->label . ($line->description !== null ? ': ' . $line->description : '')),
                        'amount' => $this->money($line->amountCents, $submission->getCurrency(), $locale),
                    ], $receipt->getLines()),
                    'total' => $this->money($receipt->getTotalCents(), $submission->getCurrency(), $locale),
                ],
                'timeline' => $this->timeline($submission, $locale),
            ],
        ];
    }

    /**
     * @return list<array{label: string, at: string}>
     */
    private function timeline(WizardSubmissionInterface $submission, string $locale): array
    {
        // [label key, moment, rank]; the rank orders events of the same second in their natural sequence.
        $events = [['created', $submission->getCreatedAt(), 0]];
        foreach ($this->contributors as $contributor) {
            foreach ($contributor->timeline($submission) as [$key, $at]) {
                $events[] = [$key, $at, str_starts_with($key, 'mail.') ? 3 : 1];
            }
        }
        if ($submission->getCompletedAt() !== null) {
            $events[] = ['completed', $submission->getCompletedAt(), 2];
        }
        if ($submission->getHandledAt() !== null) {
            $events[] = ['handled', $submission->getHandledAt(), 4];
        }
        usort($events, static fn (array $a, array $b): int => [$a[1], $a[2]] <=> [$b[1], $b[2]]);

        return array_map(fn (array $event): array => [
            'label' => $this->label('yiggle_form_wizard.submission.timeline.' . $event[0], $locale),
            'at' => $event[1]->format(\DATE_ATOM),
        ], $events);
    }

    /**
     * @return array<string, mixed>
     */
    private function contributedOverview(WizardSubmissionInterface $submission, string $locale): array
    {
        $overview = [];
        foreach ($this->contributors as $contributor) {
            $overview = [...$overview, ...$contributor->overview($submission, $locale)];
        }

        return $overview;
    }

    private function label(string $key, string $locale): string
    {
        $label = $this->translator->trans($key, [], self::DOMAIN, $locale);

        return $label === $key ? $this->translator->trans('yiggle_form_wizard.submission.timeline.mail.other', [], self::DOMAIN, $locale) : $label;
    }

    private function display(mixed $value, string $locale): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '–';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('d-m-Y');
        }
        if ($value instanceof TranslatableInterface) {
            return $value->trans($this->translator, $locale);
        }
        if (\is_bool($value)) {
            return $this->translator->trans($value ? 'yiggle_form_wizard.form.value.yes' : 'yiggle_form_wizard.form.value.no', [], 'yiggle_form_wizard', $locale);
        }
        if (\is_array($value)) {
            $parts = [];
            foreach ($value as $key => $item) {
                $text = \is_array($item) ? '(' . $this->display($item, $locale) . ')' : $this->display($item, $locale);
                $parts[] = \is_string($key) ? $key . ': ' . $text : $text;
            }

            return implode(array_is_list($value) && ! array_filter($value, \is_array(...)) ? ', ' : '; ', $parts);
        }

        return \is_scalar($value) || $value instanceof \Stringable ? (string) $value : '–';
    }

    private function money(int $cents, string $currency, string $locale): string
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);

        return (string) $formatter->formatCurrency($cents / 100, $currency);
    }
}
