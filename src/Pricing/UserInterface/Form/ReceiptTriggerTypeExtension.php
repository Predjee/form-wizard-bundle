<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\UserInterface\Form;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Submission\UserInterface\Form\Type\DynamicStepType;
use Yiggle\Hive\Submission\UserInterface\Form\Type\RepeatableRowType;

/**
 * Lets price-aware fields of a step or repeatable row refresh the live receipt when they change.
 *
 * @internal
 */
final class ReceiptTriggerTypeExtension extends AbstractTypeExtension
{
    public function __construct(
        private readonly FieldTypeRegistryInterface $registry,
        private readonly ReceiptTriggerDecider $decider,
    ) {
    }

    #[\Override]
    public static function getExtendedTypes(): iterable
    {
        return [DynamicStepType::class, RepeatableRowType::class];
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
        if ($step instanceof Step) {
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
