<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\UserInterface\Form;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Yiggle\Hive\Discount\Application\DiscountResolver;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Submission\UserInterface\Form\Type\DynamicStepType;

/**
 * Adds the optional discount code field to the last step of a form that accepts codes.
 *
 * @internal
 */
final class DiscountCodeStepTypeExtension extends AbstractTypeExtension
{
    public function __construct(
        private readonly DiscountCodeField $discountCodeField,
    ) {
    }

    #[\Override]
    public static function getExtendedTypes(): iterable
    {
        return [DynamicStepType::class];
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $step = $options['wizard_step'];
        if (! $step instanceof Step || ! $this->isLastStep($step)) {
            return;
        }

        $definition = $this->discountCodeField->definition($step->getForm());
        if ($definition !== null) {
            $builder->add(DiscountResolver::CODE_FIELD, ...$definition);
        }
    }

    private function isLastStep(Step $step): bool
    {
        $positions = array_map(static fn (Step $other): int => $other->getPosition(), iterator_to_array($step->getForm()->getSteps(), false));

        return $positions === [] || $step->getPosition() >= max($positions);
    }
}
