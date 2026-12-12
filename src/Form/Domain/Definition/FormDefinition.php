<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Definition;

use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;

/**
 * The steps and questions of a form at one moment, as a submission was answered against them.
 *
 * @api
 */
final readonly class FormDefinition
{
    public const int FORMAT = 1;

    /**
     * @param list<StepDefinition> $steps in order
     */
    public function __construct(
        public string $formUuid,
        public array $steps,
    ) {
    }

    public static function of(FormInterface $form): self
    {
        return new self($form->getUuid(), array_map(StepDefinition::of(...), $form->getOrderedSteps()));
    }

    /**
     * Identifies the content: the same steps and questions give the same hash.
     */
    public function hash(): string
    {
        return hash('sha256', json_encode($this->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return list<FieldDefinition>
     */
    public function fields(): array
    {
        return array_merge(...array_map(static fn (StepDefinition $step): array => $step->fields, $this->steps));
    }

    /**
     * @return array{format: int, formUuid: string, steps: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'format' => self::FORMAT,
            'formUuid' => $this->formUuid,
            'steps' => array_map(static fn (StepDefinition $step): array => $step->toArray(), $this->steps),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $steps = [];
        foreach (\is_array($data['steps'] ?? null) ? $data['steps'] : [] as $step) {
            if (\is_array($step)) {
                $steps[] = StepDefinition::fromArray($step);
            }
        }

        return new self((string) ($data['formUuid'] ?? ''), $steps);
    }

    /**
     * The live form with these steps and questions in place of its current ones: an unmanaged copy for readers
     * that walk a form, never to be saved.
     *
     * @internal
     */
    public function asForm(FormInterface $live): FormInterface
    {
        $form = new Form($live->getUuid(), $live->getKind());
        if (trim($live->getTitle()) !== '') {
            $form->rename($live->getTitle());
        }
        $form->changeLocale($live->getLocale());
        $form->changeMailSettings($live->getMailSettings());
        $form->changeAvailability($live->getAvailabilitySettings());
        $form->changeCompletionMessages($live->getCompletionMessages());
        $form->renderAs($live->getRenderVariant());
        $form->showSummaryAfterSending($live->getShowSummary());
        $form->followUpSubmissions($live->followsUpSubmissions());
        $form->requireCaptcha($live->isCaptchaEnabled());
        $form->keepSubmissionsFor($live->getRetentionMonths());
        $form->connectWebhooks($live->getWebhooks());
        $live->isPublished() ? $form->publish() : $form->unpublish();

        foreach ($this->steps as $stepDefinition) {
            $step = new Step($stepDefinition->uuid, $stepDefinition->kindStep);
            $step->retitle($stepDefinition->title)
                ->placeAt($stepDefinition->position)
                ->instruct($stepDefinition->instruction)
                ->showWhen($stepDefinition->conditions !== null ? ConditionSet::fromArray($stepDefinition->conditions) : null);
            foreach ($stepDefinition->fields as $position => $fieldDefinition) {
                $field = new Field();
                $field->rename($fieldDefinition->name)
                    ->relabel($fieldDefinition->label)
                    ->changeType($fieldDefinition->type)
                    ->configure($fieldDefinition->config);
                $stepField = new StepField($step, $field, $fieldDefinition->uuid);
                $stepField->placeAt($position)
                    ->makeRequired($fieldDefinition->required)
                    ->resize($fieldDefinition->width)
                    ->includeInAdminMail($fieldDefinition->includeInAdminMail)
                    ->includeInCustomerMail($fieldDefinition->includeInCustomerMail)
                    ->chargeBasePrice($fieldDefinition->basePrice)
                    ->showWhen($fieldDefinition->conditions !== null ? ConditionSet::fromArray($fieldDefinition->conditions) : null);
                $step->addStepField($stepField);
            }
            $form->addStep($step);
        }

        return $form;
    }
}
