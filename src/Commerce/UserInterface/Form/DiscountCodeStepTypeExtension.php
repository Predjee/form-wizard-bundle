<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Form;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardStepInterface;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Type\DynamicWizardStepType;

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
        return [DynamicWizardStepType::class];
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $step = $options['wizard_step'];
        if (! $step instanceof WizardStepInterface || ! $this->isLastStep($step)) {
            return;
        }

        $definition = $this->discountCodeField->definition($step->getForm());
        if ($definition !== null) {
            $builder->add(DiscountResolver::CODE_FIELD, ...$definition);
        }
    }

    private function isLastStep(WizardStepInterface $step): bool
    {
        $positions = array_map(static fn (WizardStepInterface $other): int => $other->getPosition(), iterator_to_array($step->getForm()->getSteps(), false));

        return $positions === [] || $step->getPosition() >= max($positions);
    }
}
