<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType]
final class DateFieldTypeHandler extends AbstractWizardFieldTypeHandler
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function getKey(): string
    {
        return 'date';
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

        if (! empty($config['min']) && is_string($config['min'])) {
            $min = \DateTimeImmutable::createFromFormat('Y-m-d', $config['min']) ?: null;
            if ($min) {
                $constraints[] = new Assert\GreaterThanOrEqual(value: $min, message: $this->translator->trans('yiggle_form_wizard.admin.field.date.min', [], 'yiggle_form_wizard'));
            }
        }

        if (! empty($config['max']) && is_string($config['max'])) {
            $max = \DateTimeImmutable::createFromFormat('Y-m-d', $config['max']) ?: null;
            if ($max) {
                $constraints[] = new Assert\LessThanOrEqual(value: $max, message: $this->translator->trans('yiggle_form_wizard.admin.field.date.max', [], 'yiggle_form_wizard'));
            }
        }

        // Ages are counted on the day the form is filled in, e.g. a date of birth for children of 4 to 12.
        $today = new \DateTimeImmutable('today');
        $minAge = $this->years($config['minAge'] ?? null);
        if ($minAge !== null) {
            $constraints[] = new Assert\LessThanOrEqual(
                value: $today->modify(\sprintf('-%d years', $minAge)),
                message: $this->translator->trans('yiggle_form_wizard.validation.age.min', ['%age%' => $minAge], 'yiggle_form_wizard'),
            );
        }
        $maxAge = $this->years($config['maxAge'] ?? null);
        if ($maxAge !== null) {
            $constraints[] = new Assert\GreaterThan(
                value: $today->modify(\sprintf('-%d years', $maxAge + 1)),
                message: $this->translator->trans('yiggle_form_wizard.validation.age.max', ['%age%' => $maxAge], 'yiggle_form_wizard'),
            );
        }

        return $constraints;
    }

    private function years(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value >= 0 && (int) $value <= 150 ? (int) $value : null;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'min',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.date.min',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'max',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.date.max',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'minAge',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.date.min_age',
                ],
                'colspan' => 6,
                'params' => [['name' => 'min', 'value' => '0'], ['name' => 'step', 'value' => '1']],
            ],
            [
                'name' => 'maxAge',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.date.max_age',
                ],
                'colspan' => 6,
                'params' => [['name' => 'min', 'value' => '0'], ['name' => 'step', 'value' => '1']],
            ],
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $attr = [];

        if (! empty($config['min'])) {
            $attr['min'] = (string) $config['min'];
        }
        if (! empty($config['max'])) {
            $attr['max'] = (string) $config['max'];
        }

        return [
            'required' => (bool) ($config['required'] ?? false),
            'widget' => 'single_text',
            'html5' => true,
            'attr' => $attr,
        ];
    }
}
