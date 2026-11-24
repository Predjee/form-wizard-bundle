<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Form;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountResolver;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;

/**
 * The optional discount code field on the last step of forms with discount codes switched on.
 *
 * @internal
 */
final readonly class DiscountCodeField
{
    public function __construct(
        private DiscountResolver $discounts,
        private AttemptLimiter $limiter,
        private RequestStack $requestStack,
        private ReceiptTriggerDecider $receiptTrigger,
        private TranslatorInterface $translator,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.max_discount_attempts')]
        private int $maxAttempts = 10,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.interval')]
        private int $interval = 3600,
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
            'attr' => $this->receiptTrigger->withReceiptTriggerAttr([
                'autocomplete' => 'off',
                'maxlength' => 64,
            ]),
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

        $ip = (string) $this->requestStack->getCurrentRequest()?->getClientIp();
        if ($this->limiter->isExhausted('discount', $ip, $this->maxAttempts)) {
            $context->addViolation($this->translator->trans('yiggle_form_wizard.commerce.validation.discount_rate_limited', [], 'yiggle_form_wizard'));

            return;
        }

        if ($this->discounts->usable($wizard, $code) === null) {
            $this->limiter->hit('discount', $ip, $this->interval);
            $context->addViolation($this->translator->trans('yiggle_form_wizard.commerce.validation.discount_invalid', [], 'yiggle_form_wizard'));
        }
    }
}
