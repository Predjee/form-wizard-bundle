<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Application\Service\FieldValueMapperInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

/**
 * Everything an editor needs to handle one submission: the answers by label, the receipt and what happened when.
 *
 * @internal
 */
final readonly class SubmissionDetailBuilder
{
    private const string DOMAIN = 'admin';

    public function __construct(
        private FieldValueMapperInterface $values,
        private PriceCalculatorInterface $prices,
        private ConditionEvaluatorInterface $conditions,
        private WizardFieldTypeRegistryInterface $fieldTypes,
        private TranslatorInterface $translator,
        private CommerceFeature $commerce,
        private ?SubmissionPaymentRepositoryInterface $payments = null,
    ) {
    }

    /**
     * @param array<string, \DateTimeImmutable> $notifications sent mails by notification type
     * @return array<string, mixed>
     */
    public function build(WizardSubmissionInterface $submission, array $notifications, string $locale): array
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
        $payment = $this->commerce->isEnabled() ? $this->payments?->latestOf($submission) : null;

        return [
            'id' => $submission->getUuid(),
            'handled' => $submission->getHandledAt() !== null,
            'internalNote' => $submission->getInternalNote(),
            'overview' => [
                'reference' => $submission->getUuid(),
                'status' => $this->translator->trans('yiggle_form_wizard.submission_status.' . $submission->getStatus()->value, [], 'yiggle_form_wizard', $locale),
                'paymentStatus' => $payment !== null ? $this->translator->trans('yiggle_form_wizard.email.status.' . $payment->getStatus()->value, [], 'yiggle_form_wizard', $locale) : null,
                'steps' => $steps,
                'receipt' => $receipt->isEmpty() ? null : [
                    'lines' => array_map(fn (\Yiggle\FormWizardBundle\Domain\Model\ReceiptLine $line): array => [
                        'label' => trim(($line->itemTitle !== null ? $line->itemTitle . ' – ' : '') . $line->label . ($line->description !== null ? ': ' . $line->description : '')),
                        'amount' => $this->money($line->amountCents, $submission->getCurrency(), $locale),
                    ], $receipt->getLines()),
                    'total' => $this->money($receipt->getTotalCents(), $submission->getCurrency(), $locale),
                ],
                'timeline' => $this->timeline($submission, $notifications, $locale),
            ],
        ];
    }

    /**
     * @param array<string, \DateTimeImmutable> $notifications
     * @return list<array{label: string, at: string}>
     */
    private function timeline(WizardSubmissionInterface $submission, array $notifications, string $locale): array
    {
        $events = [['created', $submission->getCreatedAt()]];
        foreach ($this->commerce->isEnabled() ? $this->payments?->paymentsOf($submission) ?? [] : [] as $payment) {
            foreach ([
                'payment_started' => $payment->getStartedAt(),
                'paid' => $payment->getPaidAt(),
                'refunded' => $payment->getRefundedAt(),
            ] as $label => $at) {
                if ($at !== null) {
                    $events[] = [$label, $at];
                }
            }
        }
        if ($submission->getCompletedAt() !== null) {
            $events[] = ['completed', $submission->getCompletedAt()];
        }
        foreach ($notifications as $type => $sentAt) {
            $events[] = ['mail.' . $type, $sentAt];
        }
        if ($submission->getHandledAt() !== null) {
            $events[] = ['handled', $submission->getHandledAt()];
        }
        usort($events, static fn (array $a, array $b): int => $a[1] <=> $b[1]);

        return array_map(fn (array $event): array => [
            'label' => $this->label('yiggle_form_wizard.submissions.timeline.' . $event[0], $locale),
            'at' => $event[1]->format(\DATE_ATOM),
        ], $events);
    }

    private function label(string $key, string $locale): string
    {
        $label = $this->translator->trans($key, [], self::DOMAIN, $locale);

        return $label === $key ? $this->translator->trans('yiggle_form_wizard.submissions.timeline.mail.other', [], self::DOMAIN, $locale) : $label;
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
            return $this->translator->trans($value ? 'yiggle_form_wizard.export.yes' : 'yiggle_form_wizard.export.no', [], 'yiggle_form_wizard', $locale);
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
