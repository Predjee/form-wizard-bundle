<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class DateFieldTypeHandler extends AbstractWizardFieldTypeHandler implements FieldTypePresentationInterface
{
    public const string KEY = CoreFieldType::DATE;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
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
                $constraints[] = new Assert\GreaterThanOrEqual(value: $min, message: $this->translator->trans('yiggle_form_wizard.form.validation.date.min', [], 'yiggle_form_wizard'));
            }
        }

        if (FieldConfig::of($config)->has('max')) {
            $max = \DateTimeImmutable::createFromFormat('Y-m-d', FieldConfig::of($config)->string('max')) ?: null;
            if ($max) {
                $constraints[] = new Assert\LessThanOrEqual(value: $max, message: $this->translator->trans('yiggle_form_wizard.form.validation.date.max', [], 'yiggle_form_wizard'));
            }
        }

        // Ages are counted on the day the form is filled in, e.g. a date of birth for children of 4 to 12.
        $today = new \DateTimeImmutable('today');
        $minAge = $this->years(FieldConfig::of($config)->get('minAge'));
        if ($minAge !== null) {
            $constraints[] = new Assert\LessThanOrEqual(
                value: $today->modify(\sprintf('-%d years', $minAge)),
                message: $this->translator->trans('yiggle_form_wizard.form.validation.age.min', [
                    '%age%' => $minAge,
                ], 'yiggle_form_wizard'),
            );
        }
        $maxAge = $this->years(FieldConfig::of($config)->get('maxAge'));
        if ($maxAge !== null) {
            $constraints[] = new Assert\GreaterThan(
                value: $today->modify(\sprintf('-%d years', $maxAge + 1)),
                message: $this->translator->trans('yiggle_form_wizard.form.validation.age.max', [
                    '%age%' => $maxAge,
                ], 'yiggle_form_wizard'),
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
                    'title' => 'yiggle_form_wizard.form.field.date.min',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'max',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.date.max',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'minAge',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.date.min_age',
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
                    'title' => 'yiggle_form_wizard.form.field.date.max_age',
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
