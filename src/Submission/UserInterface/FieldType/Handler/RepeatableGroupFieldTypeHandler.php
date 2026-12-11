<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\RowContainerFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;
use Yiggle\Hive\Submission\UserInterface\Form\Type\RepeatableGroupType;

/**
 * @internal Built-in field type handler.
 */
#[AsFieldType(self::KEY)]
final class RepeatableGroupFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, RowContainerFieldTypeInterface
{
    public const string KEY = CoreFieldType::REPEATABLE_GROUP;

    public function __construct(
        private readonly FieldTypeRegistry $registry,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'yiggle_hive.limits.max_repeatable_rows')]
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
        return RepeatableGroupType::class;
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
                    'title' => 'yiggle_hive.form.field.type.' . $key,
                ],
                'properties' => $handler->getSuluProperties(),
            ];
        }

        return [
            [
                'name' => 'minRows',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.repeatable_group.min_rows',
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
                    'title' => 'yiggle_hive.form.field.repeatable_group.max_rows',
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
                    'title' => 'yiggle_hive.form.field.repeatable_group.add_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'removeLabel',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.repeatable_group.remove_label',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'rowFields',
                'type' => 'block',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.repeatable_group.row_fields',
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
            'translation_domain' => 'yiggle_hive',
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
                'yiggle_hive.form.validation.repeatable_group.exact_rows',
                [],
                'yiggle_hive'
            ),
            minMessage: $this->translator->trans(
                'yiggle_hive.form.validation.repeatable_group.min_rows',
                [],
                'yiggle_hive'
            ),
            maxMessage: $this->translator->trans(
                'yiggle_hive.form.validation.repeatable_group.max_rows',
                [],
                'yiggle_hive'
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
