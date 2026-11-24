<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Form\Flow;

use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Flow\AbstractFlowType;
use Symfony\Component\Form\Flow\DataStorage\DataStorageInterface;
use Symfony\Component\Form\Flow\FormFlowBuilderInterface;
use Symfony\Component\Form\Flow\FormFlowCursor;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Domain\Model\Condition\VisibilityMap;
use Yiggle\FormWizardBundle\Infrastructure\DataStorage\MergingSessionDataStorage;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Condition\ConditionRowAttributes;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Type\DynamicWizardStepType;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Type\WizardNavigatorType;
use Yiggle\FormWizardBundle\Presentation\Web\Security\SpamGuard;

final class WizardFlowType extends AbstractFlowType
{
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

        $steps = \iterator_to_array($wizard->getSteps(), false);
        usort(
            $steps,
            /** @param WizardStepInterface $a @param WizardStepInterface $b */
            static fn ($a, $b): int => $a->getPosition() <=> $b->getPosition()
        );

        foreach ($steps as $stepEntity) {
            $uuid = $stepEntity->getUuid();

            $builder->addStep($uuid, DynamicWizardStepType::class, [
                'label' => $stepEntity->getTitle(),
                'help' => $stepEntity->getStepInstruction(),
                'translation_domain' => 'yiggle_form_wizard',
                'wizard_step' => $stepEntity,
                'property_path' => '[' . $uuid . ']',
            ], skip: fn (mixed $data): bool => ! $this->visibility($wizard, $data)->isStepVisible($uuid));
        }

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

        $builder->add('_wizard_id', HiddenType::class, [
            'data' => $wizard->getUuid(),
            'mapped' => false,
        ]);

        $builder->add('navigator', WizardNavigatorType::class, [
            'label_finish' => $wizard->getCompletionMessages()->getSubmitLabel() ?: 'yiggle_form_wizard.wizard.finish',
            'is_last_step' => fn (FormFlowCursor $cursor): bool => $this->isLastVisibleStep($cursor, $steps, $options['data_storage']),
            'can_move_back' => fn (FormFlowCursor $cursor): bool => $this->hasVisiblePreviousStep($cursor, $wizard, $options['data_storage']),
            'finish_hint' => fn (FormFlowCursor $cursor): ?string => $this->finishHint($cursor, $steps, $options['data_storage']),
        ]);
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
     * @param list<WizardStepInterface> $steps
     */
    private function isLastVisibleStep(FormFlowCursor $cursor, array $steps, DataStorageInterface $storage): bool
    {
        $current = $cursor->getStepIndex();
        $later = \array_slice($steps, $current + 1);
        if ($later === []) {
            return true;
        }

        $earlierStepUuids = array_map(static fn (WizardStepInterface $step): string => $step->getUuid(), \array_slice($steps, 0, $current));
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
     * @param list<WizardStepInterface> $steps
     */
    private function finishHint(FormFlowCursor $cursor, array $steps, DataStorageInterface $storage): ?string
    {
        $current = $cursor->getStepIndex();
        $later = \array_slice($steps, $current + 1);
        $conditions = array_values(array_filter(array_map(static fn (WizardStepInterface $step): ?ConditionSet => $step->getConditions(), $later)));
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
