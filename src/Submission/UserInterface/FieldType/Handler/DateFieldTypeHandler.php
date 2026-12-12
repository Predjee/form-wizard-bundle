<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AnswerDisplayInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Submission\Application\FieldValue\DateAnswer;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * @internal Built-in field type handler.
 */
#[AsFieldType(self::KEY)]
final class DateFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, AnswerDisplayInterface
{
    public const string KEY = CoreFieldType::DATE;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::Date;
    }

    #[\Override]
    public function displayValue(array $config, mixed $value): mixed
    {
        return DateAnswer::fromStored($value) ?? $value;
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return DateType::class;
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        $constraints = parent::getConstraints($config);

        $constraints[] = new Assert\Type(\DateTimeInterface::class);

        if (FieldConfig::of($config)->has('min')) {
            $min = \DateTimeImmutable::createFromFormat('Y-m-d', FieldConfig::of($config)->string('min')) ?: null;
            if ($min) {
                $constraints[] = new Assert\GreaterThanOrEqual(value: $min, message: $this->translator->trans('yiggle_hive.form.validation.date.min', [], 'yiggle_hive'));
            }
        }

        if (FieldConfig::of($config)->has('max')) {
            $max = \DateTimeImmutable::createFromFormat('Y-m-d', FieldConfig::of($config)->string('max')) ?: null;
            if ($max) {
                $constraints[] = new Assert\LessThanOrEqual(value: $max, message: $this->translator->trans('yiggle_hive.form.validation.date.max', [], 'yiggle_hive'));
            }
        }

        // Ages are counted on the day the form is filled in, e.g. a date of birth for children of 4 to 12.
        $today = new \DateTimeImmutable('today');
        $minAge = $this->years(FieldConfig::of($config)->get('minAge'));
        if ($minAge !== null) {
            $constraints[] = new Assert\LessThanOrEqual(
                value: $today->modify(\sprintf('-%d years', $minAge)),
                message: $this->translator->trans('yiggle_hive.form.validation.age.min', [
                    '%age%' => $minAge,
                ], 'yiggle_hive'),
            );
        }
        $maxAge = $this->years(FieldConfig::of($config)->get('maxAge'));
        if ($maxAge !== null) {
            $constraints[] = new Assert\GreaterThan(
                value: $today->modify(\sprintf('-%d years', $maxAge + 1)),
                message: $this->translator->trans('yiggle_hive.form.validation.age.max', [
                    '%age%' => $maxAge,
                ], 'yiggle_hive'),
            );
        }

        return $constraints;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'min',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.date.min',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'max',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.date.max',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'minAge',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.date.min_age',
                ],
                'colspan' => 6,
                'params' => [[
                    'name' => 'min',
                    'value' => '0',
                ], [
                    'name' => 'step',
                    'value' => '1',
                ]],
            ],
            [
                'name' => 'maxAge',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_hive.form.field.date.max_age',
                ],
                'colspan' => 6,
                'params' => [[
                    'name' => 'min',
                    'value' => '0',
                ], [
                    'name' => 'step',
                    'value' => '1',
                ]],
            ],
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $attr = [];

        if (FieldConfig::of($config)->has('min')) {
            $attr['min'] = FieldConfig::of($config)->string('min');
        }
        if (FieldConfig::of($config)->has('max')) {
            $attr['max'] = FieldConfig::of($config)->string('max');
        }

        return [
            'required' => FieldConfig::of($config)->bool('required'),
            'widget' => 'single_text',
            'html5' => true,
            'attr' => $attr,
        ];
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-calendar';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_BASIC;
    }

    private function years(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value >= 0 && (int) $value <= 150 ? (int) $value : null;
    }
}
