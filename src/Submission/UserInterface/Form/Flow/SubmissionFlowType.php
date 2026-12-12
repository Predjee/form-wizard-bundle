<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Form\Flow;

use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Flow\AbstractFlowType;
use Symfony\Component\Form\Flow\DataStorage\DataStorageInterface;
use Symfony\Component\Form\Flow\FormFlowBuilderInterface;
use Symfony\Component\Form\Flow\FormFlowCursor;
use Symfony\Component\Form\Flow\FormFlowInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\Condition\VisibilityMap;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Shared\Application\Session\SubmissionFlowSession;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\UserInterface\Form\Condition\ConditionRowAttributes;
use Yiggle\Hive\Submission\UserInterface\Form\Type\DynamicStepType;
use Yiggle\Hive\Submission\UserInterface\Form\Type\StepNavigatorType;
use Yiggle\Hive\Submission\UserInterface\Security\SpamGuard;

/**
 * @internal
 */
final class SubmissionFlowType extends AbstractFlowType
{
    /**
     * The posted field that names the form, so a page with several forms knows which one was sent.
     */
    public const string FORM_ID_FIELD = '_hive_form_id';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ConditionEvaluatorInterface $conditionEvaluator,
        private readonly ConditionRowAttributes $conditionRowAttributes,
        private readonly ?SpamGuard $spamGuard = null,
    ) {
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['hive_form']);
        $resolver->setAllowedTypes('hive_form', FormInterface::class);

        $resolver->setDefaults([
            'data_class' => null,
            'step_property_path' => '[currentStep]',
            'data_storage' => fn (Options $options): MergingSessionDataStorage => new MergingSessionDataStorage(
                SubmissionFlowSession::answersKey($options['hive_form']->getUuid()),
                $this->requestStack
            ),
        ]);
    }

    #[\Override]
    public function buildFormFlow(FormFlowBuilderInterface $builder, array $options): void
    {
        $hiveForm = $options['hive_form'];

        $steps = $this->sortedSteps($hiveForm);

        foreach ($steps as $stepEntity) {
            $uuid = $stepEntity->getUuid();

            $builder->addStep($uuid, DynamicStepType::class, [
                'label' => $stepEntity->getTitle(),
                'help' => $stepEntity->getStepInstruction(),
                'translation_domain' => 'yiggle_hive',
                'step' => $stepEntity,
                'property_path' => '[' . $uuid . ']',
            ], skip: fn (mixed $data): bool => ! $this->visibility($hiveForm, $data)->isStepVisible($uuid));
        }

        $this->addSpamChecks($builder, $hiveForm);
        $builder->add(self::FORM_ID_FIELD, HiddenType::class, [
            'data' => $hiveForm->getUuid(),
            'mapped' => false,
        ]);

        $builder->add('navigator', StepNavigatorType::class, [
            'label_finish' => $hiveForm->getCompletionMessages()->getSubmitLabel() ?: 'yiggle_hive.submission.flow.finish',
            'is_last_step' => fn (FormFlowCursor $cursor): bool => $this->isLastVisibleStep($cursor, $steps, $options['data_storage']),
            'can_move_back' => fn (FormFlowCursor $cursor): bool => $this->hasVisiblePreviousStep($cursor, $hiveForm, $options['data_storage']),
            'finish_hint' => fn (FormFlowCursor $cursor): ?string => $this->finishHint($cursor, $steps, $options['data_storage']),
        ]);
    }

    #[\Override]
    public function buildViewFlow(FormView $view, FormFlowInterface $form, array $options): void
    {
        $hiveForm = $options['hive_form'];
        $view->vars['step_conditions'] = $this->laterStepConditions($form->getCursor(), $this->sortedSteps($hiveForm), $form->getViewData());
    }

    /**
     * Names the posted fields and the theme blocks, which host templates and the website scripts rely on.
     */
    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'hive_flow';
    }

    /**
     * @param FormFlowBuilderInterface<mixed> $builder
     */
    private function addSpamChecks(FormFlowBuilderInterface $builder, FormInterface $hiveForm): void
    {
        if ($this->spamGuard?->usesHoneypot() === true) {
            // Hidden from people (and screen readers); bots that fill every field reveal themselves.
            $builder->add(SpamGuard::HONEYPOT, TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => false,
                'row_attr' => [
                    'hidden' => 'hidden',
                    'aria-hidden' => 'true',
                ],
                'attr' => [
                    'tabindex' => '-1',
                    'autocomplete' => 'off',
                ],
            ]);
        }

        if ($this->spamGuard?->usesTimeCheck() === true) {
            $builder->add(SpamGuard::OPENED, HiddenType::class, [
                'mapped' => false,
                'data' => $this->spamGuard->openedStamp($hiveForm->getUuid()),
            ]);
        }
    }

    /**
     * @return list<Step>
     */
    private function sortedSteps(FormInterface $hiveForm): array
    {
        $steps = \iterator_to_array($hiveForm->getSteps(), false);
        usort($steps, static fn (Step $a, Step $b): int => $a->getPosition() <=> $b->getPosition());

        return $steps;
    }

    /**
     * Rules per later step, keyed by step uuid, so the step overview can follow the current step's answers live.
     *
     * @param list<Step> $steps
     * @return array<string, string>
     */
    private function laterStepConditions(FormFlowCursor $cursor, array $steps, mixed $data): array
    {
        $current = $cursor->getStepIndex();
        if (! isset($steps[$current])) {
            return [];
        }

        $answers = $this->visibility($steps[$current]->getForm(), $data)->filter(SubmissionFlowData::fromArray(\is_array($data) ? $data : [])->steps);
        $conditions = [];
        foreach (\array_slice($steps, $current + 1) as $step) {
            if ($step->getConditions() !== null) {
                $conditions[$step->getUuid()] = $this->conditionRowAttributes->forStep($steps[$current]->getUuid(), $step->getConditions(), $answers);
            }
        }

        return $conditions;
    }

    private function visibility(FormInterface $hiveForm, mixed $data): VisibilityMap
    {
        return $this->conditionEvaluator->visibleFields($hiveForm, SubmissionFlowData::fromArray(\is_array($data) ? $data : [])->steps);
    }

    /**
     * "Finish" may only replace "Next" when no later step can still appear. A later step whose rules
     * look at the current step (or beyond) could appear after this step's answers, so it keeps "Next";
     * moving next then finishes automatically if every remaining step turns out to be skipped.
     *
     * @param list<Step> $steps
     */
    private function isLastVisibleStep(FormFlowCursor $cursor, array $steps, DataStorageInterface $storage): bool
    {
        $current = $cursor->getStepIndex();
        $later = \array_slice($steps, $current + 1);
        if ($later === []) {
            return true;
        }

        $earlierStepUuids = array_map(static fn (Step $step): string => $step->getUuid(), \array_slice($steps, 0, $current));
        $visibility = $this->visibility($steps[0]->getForm(), $storage->load());

        foreach ($later as $step) {
            $conditions = $step->getConditions();
            if ($conditions === null || $visibility->isStepVisible($step->getUuid())) {
                return false;
            }

            foreach ($conditions->rules as $rule) {
                if (! \in_array($rule->field->stepUuid, $earlierStepUuids, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Only when every later step has a rule (and could be skipped) can "Next" turn out to finish the form.
     *
     * @param list<Step> $steps
     */
    private function finishHint(FormFlowCursor $cursor, array $steps, DataStorageInterface $storage): ?string
    {
        $current = $cursor->getStepIndex();
        $later = \array_slice($steps, $current + 1);
        $conditions = array_values(array_filter(array_map(static fn (Step $step): ?ConditionSet => $step->getConditions(), $later)));
        if ($later === [] || \count($conditions) !== \count($later)) {
            return null;
        }

        $stored = $storage->load();
        $answers = $this->visibility($steps[0]->getForm(), $stored)->filter(SubmissionFlowData::fromArray(\is_array($stored) ? $stored : [])->steps);

        return $this->conditionRowAttributes->forLaterSteps($steps[$current]->getUuid(), $conditions, $answers);
    }

    private function hasVisiblePreviousStep(FormFlowCursor $cursor, FormInterface $hiveForm, DataStorageInterface $storage): bool
    {
        $visibility = $this->visibility($hiveForm, $storage->load());
        return array_any(\array_slice($cursor->getSteps(), 0, $cursor->getStepIndex()), fn (string $stepUuid): bool => $visibility->isStepVisible($stepUuid));
    }
}
