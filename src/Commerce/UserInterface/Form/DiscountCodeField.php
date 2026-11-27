<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Form;

use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Discount\DiscountCodeCheck;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * The optional discount code field on the last step of forms with discount codes switched on.
 *
 * @internal
 */
final readonly class DiscountCodeField
{
    public function __construct(
        private DiscountResolver $discounts,
        private DiscountCodeCheck $codes,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array{0: class-string<TextType>, 1: array<string, mixed>}|null null when the form takes no codes
     */
    public function definition(WizardFormInterface $wizard): ?array
    {
        if (! $this->discounts->acceptsCodes($wizard)) {
            return null;
        }

        return [TextType::class, [
            'label' => 'yiggle_form_wizard.commerce.discount_code.label',
            'help' => 'yiggle_form_wizard.commerce.discount_code.help',
            'translation_domain' => 'yiggle_form_wizard',
            'required' => false,
            'row_attr' => [
                'class' => 'yw-field',
                'data-yw-width' => 6,
            ],
            'attr' => [
                'autocomplete' => 'off',
                'maxlength' => 64,
                // Only a finished code refreshes the receipt: every unknown code counts as an attempt.
                'data-action' => 'change->yiggle--form-wizard-bundle--receipt-trigger#update',
            ],
            'constraints' => [
                new Assert\Length(max: 64),
                new Assert\Callback(fn (mixed $code, ExecutionContextInterface $context) => $this->validate($wizard, $code, $context)),
            ],
        ]];
    }

    // The same message for unknown, expired and used-up codes, so trying codes reveals nothing.
    private function validate(WizardFormInterface $wizard, mixed $code, ExecutionContextInterface $context): void
    {
        if (! \is_string($code) || trim($code) === '') {
            return;
        }

        if ($this->codes->isLimited()) {
            $context->addViolation($this->translator->trans('yiggle_form_wizard.commerce.validation.discount_rate_limited', [], 'yiggle_form_wizard'));

            return;
        }

        if ($this->codes->usable($wizard, $code) === null) {
            $context->addViolation($this->translator->trans('yiggle_form_wizard.commerce.validation.discount_invalid', [], 'yiggle_form_wizard'));
        }
    }
}
