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
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Submission\Application\Flow\WizardFlowData;
use Yiggle\Hive\Submission\UserInterface\Form\Condition\ConditionRowAttributes;
use Yiggle\Hive\Submission\UserInterface\Form\Type\DynamicWizardStepType;
use Yiggle\Hive\Submission\UserInterface\Form\Type\WizardNavigatorType;
use Yiggle\Hive\Submission\UserInterface\Security\SpamGuard;

/**
 * @internal
 */
final class WizardFlowType extends AbstractFlowType
{
    /**
     * The posted field that names the wizard, so a page with several wizards knows which one was sent.
     */
    public const string WIZARD_ID_FIELD = '_wizard_id';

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
        $resolver->setRequired(['wizard']);
        $resolver->setAllowedTypes('wizard', WizardFormInterface::class);

        $resolver->setDefaults([
            'data_class' => null,
            'step_property_path' => '[currentStep]',
            'data_storage' => fn (Options $options): MergingSessionDataStorage => new MergingSessionDataStorage(
                'wizard_' . $options['wizard']->getUuid(),
                $this->requestStack
            ),
        ]);
    }

    #[\Override]
    public function buildFormFlow(FormFlowBuilderInterface $builder, array $options): void
    {
        /** @var WizardFormInterface $wizard */
        $wizard = $options['wizard'];

        $steps = $this->sortedSteps($wizard);

        foreach ($steps as $stepEntity) {
            $uuid = $stepEntity->getUuid();

            $builder->addStep($uuid, DynamicWizardStepType::class, [
                'label' => $stepEntity->getTitle(),
                'help' => $stepEntity->getStepInstruction(),
                'translation_domain' => 'yiggle_hive',
                'wizard_step' => $stepEntity,
                'property_path' => '[' . $uuid . ']',
            ], skip: fn (mixed $data): bool => ! $this->visibility($wizard, $data)->isStepVisible($uuid));
        }

        $this->addSpamChecks($builder, $wizard);
        $builder->add(self::WIZARD_ID_FIELD, HiddenType::class, [
            'data' => $wizard->getUuid(),
            'mapped' => false,
        ]);

        $builder->add('navigator', WizardNavigatorType::class, [
            'label_finish' => $wizard->getCompletionMessages()->getSubmitLabel() ?: 'yiggle_hive.submission.wizard.finish',
            'is_last_step' => fn (FormFlowCursor $cursor): bool => $this->isLastVisibleStep($cursor, $steps, $options['data_storage']),
            'can_move_back' => fn (FormFlowCursor $cursor): bool => $this->hasVisiblePreviousStep($cursor, $wizard, $options['data_storage']),
            'finish_hint' => fn (FormFlowCursor $cursor): ?string => $this->finishHint($cursor, $steps, $options['data_storage']),
        ]);
    }

    #[\Override]
    public function buildViewFlow(FormView $view, FormFlowInterface $form, array $options): void
    {
        /** @var WizardFormInterface $wizard */
        $wizard = $options['wizard'];
        $view->vars['step_conditions'] = $this->laterStepConditions($form->getCursor(), $this->sortedSteps($wizard), $form->getViewData());
    }

    /**
     * @param FormFlowBuilderInterface<mixed> $builder
     */
    private function addSpamChecks(FormFlowBuilderInterface $builder, WizardFormInterface $wizard): void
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
                'data' => $this->spamGuard->openedStamp($wizard->getUuid()),
            ]);
        }
    }

    /**
     * @return list<WizardStep>
     */
    private function sortedSteps(WizardFormInterface $wizard): array
    {
        $steps = \iterator_to_array($wizard->getSteps(), false);
        usort($steps, static fn (WizardStep $a, WizardStep $b): int => $a->getPosition() <=> $b->getPosition());

        return $steps;
    }

    /**
     * Rules per later step, keyed by step uuid, so the step overview can follow the current step's answers live.
     *
     * @param list<WizardStep> $steps
     * @return array<string, string>
     */
    private function laterStepConditions(FormFlowCursor $cursor, array $steps, mixed $data): array
    {
        $current = $cursor->getStepIndex();
        if (! isset($steps[$current])) {
            return [];
        }

        $answers = $this->visibility($steps[$current]->getForm(), $data)->filter(WizardFlowData::fromArray(\is_array($data) ? $data : [])->steps);
        $conditions = [];
        foreach (\array_slice($steps, $current + 1) as $step) {
            if ($step->getConditions() !== null) {
                $conditions[$step->getUuid()] = $this->conditionRowAttributes->forStep($steps[$current]->getUuid(), $step->getConditions(), $answers);
            }
        }

        return $conditions;
    }

    private function visibility(WizardFormInterface $wizard, mixed $data): VisibilityMap
    {
        return $this->conditionEvaluator->visibleFields($wizard, WizardFlowData::fromArray(\is_array($data) ? $data : [])->steps);
    }

    /**
     * "Finish" may only replace "Next" when no later step can still appear. A later step whose rules
     * look at the current step (or beyond) could appear after this step's answers, so it keeps "Next";
     * moving next then finishes automatically if every remaining step turns out to be skipped.
     *
     * @param list<WizardStep> $steps
     */
    private function isLastVisibleStep(FormFlowCursor $cursor, array $steps, DataStorageInterface $storage): bool
    {
        $current = $cursor->getStepIndex();
        $later = \array_slice($steps, $current + 1);
        if ($later === []) {
            return true;
        }

        $earlierStepUuids = array_map(static fn (WizardStep $step): string => $step->getUuid(), \array_slice($steps, 0, $current));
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
     * Only when every later step has a rule (and could be skipped) can "Next" turn out to finish the wizard.
     *
     * @param list<WizardStep> $steps
     */
    private function finishHint(FormFlowCursor $cursor, array $steps, DataStorageInterface $storage): ?string
    {
        $current = $cursor->getStepIndex();
        $later = \array_slice($steps, $current + 1);
        $conditions = array_values(array_filter(array_map(static fn (WizardStep $step): ?ConditionSet => $step->getConditions(), $later)));
        if ($later === [] || \count($conditions) !== \count($later)) {
            return null;
        }

        $stored = $storage->load();
        $answers = $this->visibility($steps[0]->getForm(), $stored)->filter(WizardFlowData::fromArray(\is_array($stored) ? $stored : [])->steps);

        return $this->conditionRowAttributes->forLaterSteps($steps[$current]->getUuid(), $conditions, $answers);
    }

    private function hasVisiblePreviousStep(FormFlowCursor $cursor, WizardFormInterface $wizard, DataStorageInterface $storage): bool
    {
        $visibility = $this->visibility($wizard, $storage->load());
        return array_any(\array_slice($cursor->getSteps(), 0, $cursor->getStepIndex()), fn ($stepUuid): bool => $visibility->isStepVisible($stepUuid));
    }
}
