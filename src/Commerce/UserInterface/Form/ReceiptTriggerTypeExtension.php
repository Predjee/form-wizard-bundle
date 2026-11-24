<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Form;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Type\DynamicWizardStepType;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Type\WizardRepeatableRowType;

/**
 * Lets price-aware fields of a step or repeatable row refresh the live receipt when they change.
 *
 * @internal
 */
final class ReceiptTriggerTypeExtension extends AbstractTypeExtension
{
    public function __construct(
        private readonly WizardFieldTypeRegistryInterface $registry,
        private readonly ReceiptTriggerDecider $decider,
    ) {
    }

    #[\Override]
    public static function getExtendedTypes(): iterable
    {
        return [DynamicWizardStepType::class, WizardRepeatableRowType::class];
    }

    #[\Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        foreach ($this->fieldConfigs($options) as $name => [$type, $config]) {
            $child = $view->children[$name] ?? null;
            if ($child === null || ! $this->registry->has($type)) {
                continue;
            }

            if ($this->decider->shouldAttach($this->registry->get($type), $config)) {
                /** @var array<string, mixed> $attr */
                $attr = $child->vars['attr'] ?? [];
                $child->vars['attr'] = $this->decider->withReceiptTriggerAttr($attr);
            }
        }
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    private function fieldConfigs(array $options): array
    {
        $configs = [];

        $step = $options['wizard_step'] ?? null;
        if ($step instanceof WizardStepInterface) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $configs[$field->getName()] = [$field->getType(), $field->getConfig()];
            }

            return $configs;
        }

        $rowFields = $options['row_fields_config'] ?? [];
        foreach (\is_array($rowFields) ? $rowFields : [] as $fieldConfig) {
            if (\is_array($fieldConfig) && \is_string($fieldConfig['name'] ?? null) && \is_string($fieldConfig['type'] ?? null)) {
                /** @var array<string, mixed> $fieldConfig */
                $configs[$fieldConfig['name']] = [$fieldConfig['type'], $fieldConfig];
            }
        }

        return $configs;
    }
}
