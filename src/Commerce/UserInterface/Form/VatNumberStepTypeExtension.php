<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Form;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\VatNumberVerifier;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldRole;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Submission\UserInterface\Form\Type\DynamicWizardStepType;

/**
 * Checks the answer of the field with the VAT number role: its format always, its registration in the EU VAT register
 * when the shop asks for it. A register that cannot answer never stops the visitor.
 *
 * @internal
 */
final class VatNumberStepTypeExtension extends AbstractTypeExtension
{
    private const string MESSAGE = 'yiggle_form_wizard.commerce.validation.';

    public function __construct(
        private readonly VatNumberVerifier $verifier,
        private readonly TranslatorInterface $translator,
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
        $name = $step instanceof WizardStep ? $this->vatNumberField($step) : null;
        if ($name === null) {
            return;
        }

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($name): void {
            $form = $event->getForm();
            if (! $form->has($name)) {
                return;
            }
            $field = $form->get($name);
            $answer = $field->getData();
            if (! \is_string($answer) || trim($answer) === '' || ! $field->isValid()) {
                return;
            }

            $number = VatNumber::fromPrefixed($answer);
            $error = match (true) {
                $number === null => 'vat_number_format',
                $this->verifier->verify($number) === null => 'vat_number_unknown',
                default => null,
            };
            if ($error !== null) {
                $field->addError(new FormError($this->translator->trans(self::MESSAGE . $error, [], 'yiggle_form_wizard')));
            }
        });
    }

    private function vatNumberField(WizardStep $step): ?string
    {
        foreach ($step->getStepFields() as $stepField) {
            $field = $stepField->getField();
            if (FieldRole::fromConfig($field->getConfig()['role'] ?? null) === FieldRole::VatNumber && FieldRole::VatNumber->fitsType($field->getType())) {
                return $field->getName();
            }
        }

        return null;
    }
}
