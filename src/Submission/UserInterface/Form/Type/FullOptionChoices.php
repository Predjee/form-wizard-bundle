<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Form\Type;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\FormCapacities;

/**
 * Choice options without places left: they stay visible with "– Full" after their label but cannot be chosen, and
 * the server refuses them whatever is posted.
 *
 * @internal
 */
final readonly class FullOptionChoices
{
    public function __construct(
        private ?CapacityService $capacity = null,
        private ?TranslatorInterface $translator = null,
    ) {
    }

    /**
     * @return array<string, list<string>> full option values per field name
     */
    public function of(Step $step): array
    {
        return $this->capacity?->fullOptions($step->getForm())[$step->getUuid()] ?? [];
    }

    /**
     * The full options of the fields inside one repeatable group, per row field name.
     *
     * @param array<string, list<string>> $full full option values per field of the step
     *
     * @return array<string, list<string>>
     */
    public function inRows(array $full, string $group): array
    {
        $prefix = FormCapacities::rowField($group, '');
        $rows = [];
        foreach ($full as $key => $values) {
            if (str_starts_with((string) $key, $prefix)) {
                $rows[substr((string) $key, \strlen($prefix))] = $values;
            }
        }

        return $rows;
    }

    /**
     * Marks the full options in the label and refuses them on submit.
     *
     * @param array<string, mixed> $fieldOptions
     * @param list<string> $full
     *
     * @return array<string, mixed>
     */
    public function labelAndRefuse(array $fieldOptions, array $full): array
    {
        if ($full === []) {
            return $fieldOptions;
        }

        $suffix = $this->translator?->trans('yiggle_hive.submission.capacity.option_full_label', [], 'yiggle_hive') ?? 'Full';
        $fieldOptions['choice_label'] = static fn (mixed $choice, string $label, string $value): string => \in_array($value, $full, true) ? $label . ' – ' . $suffix : $label;
        $fieldOptions['constraints'][] = new Assert\Callback(function (mixed $value, ExecutionContextInterface $context) use ($full): void {
            foreach (\is_array($value) ? $value : [$value] as $chosen) {
                if (\is_scalar($chosen) && \in_array((string) $chosen, $full, true)) {
                    $context->addViolation($this->translator?->trans('yiggle_hive.submission.capacity.option_full', [], 'yiggle_hive') ?? 'This option is full.');

                    return;
                }
            }
        });

        return $fieldOptions;
    }

    /**
     * Disables the full options in the rendered choice, on top of the attributes the field already has. Applied
     * last, because the condition options rebuild the choice attributes.
     *
     * @param array<string, mixed> $options
     * @param list<string> $full
     *
     * @return array<string, mixed>
     */
    public function disable(array $options, array $full): array
    {
        if ($full === []) {
            return $options;
        }

        $attributes = $options['choice_attr'] ?? [];
        $options['choice_attr'] = static function (mixed $choice, string $label, string $value) use ($attributes, $full): array {
            $attr = \is_callable($attributes) ? $attributes($choice, $label, $value) : ($attributes[$label] ?? []);
            if (\in_array($value, $full, true)) {
                $attr['disabled'] = 'disabled';
            }

            return \is_array($attr) ? $attr : [];
        };

        return $options;
    }
}
