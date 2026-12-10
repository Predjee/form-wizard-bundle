<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Payload;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Webhook\WebhookEvent;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The JSON document a webhook receives; its schema is documented in docs/user/building-forms.md.
 *
 * @internal
 */
final readonly class WebhookPayloadBuilder
{
    public const int VERSION = 1;

    /**
     * @param iterable<WebhookPayloadContributorInterface> $contributors
     */
    public function __construct(
        private ConditionEvaluatorInterface $conditions,
        private FieldValueMapper $values,
        private FieldTypeRegistryInterface $fieldTypes,
        private TranslatorInterface $translator,
        private ClockInterface $clock = new NativeClock(),
        #[AutowireIterator(WebhookPayloadContributorInterface::TAG)]
        private iterable $contributors = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(SubmissionInterface $submission, WebhookEvent $event, string $deliveryId): array
    {
        $form = $submission->getForm();
        $data = $submission->getData();
        $visible = $this->conditions->visibleFields($form, $data)->filter($data);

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
                ...$this->submissionFields($submission),
            ],
            'answers' => $this->answers($form, $visible),
            ...$this->sections($submission),
        ];
    }

    /**
     * Every question that takes an answer, also a hidden one (null), so a receiver sees the same keys each time.
     *
     * @param array<string, array<string, mixed>> $visible
     *
     * @return list<array<string, mixed>>
     */
    private function answers(FormInterface $form, array $visible): array
    {
        $answers = [];
        foreach ($form->getOrderedSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if (! $this->fieldTypes->takesAnswers($field->getType())) {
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
     * @return array<string, scalar|null>
     */
    private function submissionFields(SubmissionInterface $submission): array
    {
        $fields = [];
        foreach ($this->contributors as $contributor) {
            $fields = [...$fields, ...$contributor->submissionFields($submission)];
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function sections(SubmissionInterface $submission): array
    {
        $sections = [];
        foreach ($this->contributors as $contributor) {
            $sections = [...$sections, ...$contributor->sections($submission)];
        }

        return $sections;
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
