<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\Form\Type\WizardRepeatableGroupType;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class RepeatableGroupFieldTypeHandler extends AbstractWizardFieldTypeHandler implements FieldTypePresentationInterface
{
    public const string KEY = CoreFieldType::REPEATABLE_GROUP;

    public function __construct(
        private readonly WizardFieldTypeRegistry $registry,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'yiggle_form_wizard.limits.max_repeatable_rows')]
        private readonly int $maxRepeatableRows,
    ) {
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [ConditionOperator::IsFilled, ConditionOperator::IsEmpty];
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return WizardRepeatableGroupType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        $types = [];
        foreach ($this->registry->all() as $key => $handler) {
            if ($key === self::KEY) {
                continue;
            }
            if (! $handler->isAllowedInsideRepeatableGroup()) {
                continue;
            }

            $types[$key] = [
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.type.' . $key,
                ],
                'properties' => $handler->getSuluProperties(),
            ];
        }

        return [
            [
                'name' => 'minRows',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.repeatable_group.min_rows',
                ],
                'colspan' => 6,
                'params' => [
                    [
                        'name' => 'min',
                        'value' => '0',
                    ],
                    [
                        'name' => 'step',
                        'value' => '1',
                    ],
                ],
            ],
            [
                'name' => 'maxRows',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.repeatable_group.max_rows',
                ],
                'colspan' => 6,
                'params' => [
                    [
                        'name' => 'min',
                        'value' => '0',
                    ],
                    [
                        'name' => 'step',
                        'value' => '1',
                    ],
                ],
            ],
            [
                'name' => 'addLabel',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.repeatable_group.add_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'removeLabel',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.repeatable_group.remove_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'rowFields',
                'type' => 'block',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.repeatable_group.row_fields',
                ],
                'types' => $types,
            ],
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        return [
            'fields_config' => $config,
            'label' => FieldConfig::of($config)->nullableString('label'),
            'required' => FieldConfig::of($config)->bool('required'),
            'translation_domain' => 'yiggle_form_wizard',
            'data_class' => null,
            'error_bubbling' => false,
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        $constraints = parent::getConstraints($config);
        $minimum = max(0, FieldConfig::of($config)->int('minRows', 0));
        $configuredMaximum = FieldConfig::of($config)->int('maxRows', 0);
        $globalMaximum = max(1, $this->maxRepeatableRows);
        $maximum = $configuredMaximum > 0
            ? min($configuredMaximum, $globalMaximum)
            : $globalMaximum;

        $constraints[] = new Assert\Count(
            min: $minimum,
            max: $maximum,
            exactMessage: $this->translator->trans(
                'yiggle_form_wizard.form.validation.repeatable_group.exact_rows',
                [],
                'yiggle_form_wizard'
            ),
            minMessage: $this->translator->trans(
                'yiggle_form_wizard.form.validation.repeatable_group.min_rows',
                [],
                'yiggle_form_wizard'
            ),
            maxMessage: $this->translator->trans(
                'yiggle_form_wizard.form.validation.repeatable_group.max_rows',
                [],
                'yiggle_form_wizard'
            ),
        );

        return $constraints;
    }

    #[\Override]
    public function isAllowedInsideRepeatableGroup(): bool
    {
        return false;
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-th-list';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_ADVANCED;
    }
}
