<?php

declare(strict_types=1);

namespace Yiggle\Hive\Webhook\Application\Payload;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The JSON document a webhook receives; its schema is documented in docs/user/building-forms.md.
 *
 * @internal
 */
final readonly class WebhookPayloadBuilder
{
    public const int VERSION = 1;

    /**
     * @param iterable<WebhookSubmissionFieldsInterface> $submissionFields
     */
    public function __construct(
        private ConditionEvaluatorInterface $conditions,
        private SubmissionReceipts $receipts,
        private FieldValueMapper $values,
        private WizardFieldTypeRegistryInterface $fieldTypes,
        private TranslatorInterface $translator,
        private CommerceFeature $commerce,
        private ClockInterface $clock = new NativeClock(),
        #[AutowireIterator(WebhookSubmissionFieldsInterface::TAG)]
        private iterable $submissionFields = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(WizardSubmissionInterface $submission, WebhookEvent $event, string $deliveryId): array
    {
        $form = $submission->getForm();
        $data = $submission->getData();
        $visible = $this->conditions->visibleFields($form, $data)->filter($data);

        $receipt = $this->receipts->of($submission, $visible);
        $commerce = $this->commerce->isEnabled();

        return [
            'version' => self::VERSION,
            'id' => $deliveryId,
            'event' => $event->value,
            'occurredAt' => $this->clock->now()->format(\DATE_ATOM),
            'form' => [
                'id' => $form->getUuid(),
                'title' => $form->getTitle(),
            ],
            'submission' => [
                'reference' => $submission->getUuid(),
                'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
                'status' => $submission->getStatus()->value,
                ...$this->extraFields($submission),
                'currency' => $commerce ? $submission->getCurrency() : null,
                'totalCents' => $commerce ? $submission->getTotalAmountCents() ?? $receipt->getTotalCents() : null,
            ],
            'answers' => $this->answers($form, $visible),
            'receipt' => $commerce ? self::receipt($receipt) : null,
        ];
    }

    /**
     * Every question that takes an answer, also a hidden one (null), so a receiver sees the same keys each time.
     *
     * @param array<string, array<string, mixed>> $visible
     *
     * @return list<array<string, mixed>>
     */
    private function answers(WizardFormInterface $form, array $visible): array
    {
        $answers = [];
        foreach ($form->getOrderedSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($this->fieldTypes->has($field->getType()) && $this->fieldTypes->get($field->getType()) instanceof DisplayOnlyFieldTypeInterface) {
                    continue;
                }
                $value = $visible[$step->getUuid()][$field->getName()] ?? null;
                $answers[] = [
                    'step' => $step->getUuid(),
                    'name' => $field->getName(),
                    'label' => $field->getLabel() ?: $field->getName(),
                    'type' => $field->getType(),
                    'value' => $this->scalarize($value),
                    'display' => $this->scalarize($this->values->map($field, $value)),
                ];
            }
        }

        return $answers;
    }

    /**
     * @return array<string, mixed>
     */
    private static function receipt(WizardReceiptInterface $receipt): array
    {
        return [
            'currency' => $receipt->getCurrency(),
            'lines' => array_map(static fn (ReceiptLine $line): array => [
                'label' => $line->label,
                'description' => $line->description,
                'group' => $line->groupTitle,
                'item' => $line->itemTitle,
                'amountCents' => $line->amountCents,
            ], $receipt->getLines()),
            'subtotalCents' => $receipt->getSubtotalCents(),
            'vat' => array_map(static fn (array $vat): array => [
                'rate' => $vat['rate']->isExempt() ? 'exempt' : $vat['rate']->getPercentage(),
                'category' => $vat['rate']->category->value,
                'country' => $vat['rate']->country,
                'scheme' => $vat['rate']->scheme->value,
                'netCents' => $vat['net'],
                'vatCents' => $vat['vat'],
            ], $receipt->getVatBreakdown()),
            'totalCents' => $receipt->getTotalCents(),
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    private function extraFields(WizardSubmissionInterface $submission): array
    {
        $fields = [];
        foreach ($this->submissionFields as $provider) {
            $fields = [...$fields, ...$provider->fields($submission)];
        }

        return $fields;
    }

    private function scalarize(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if ($value instanceof TranslatableInterface) {
            return $value->trans($this->translator);
        }
        if (\is_array($value)) {
            return array_map($this->scalarize(...), $value);
        }
        if (\is_object($value)) {
            return $value instanceof \JsonSerializable ? $value : (method_exists($value, '__toString') ? (string) $value : null);
        }

        return $value;
    }
}
