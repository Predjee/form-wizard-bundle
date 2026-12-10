<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\UserInterface\Form;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Submission\UserInterface\Form\Type\DynamicStepType;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;

/**
 * Checks the answer of the field with the tax id role as the regime of the seller's country reads it: its format
 * always, a register where the regime and the shop ask it. A register that cannot answer never stops the visitor.
 *
 * @internal
 */
final class TaxIdStepTypeExtension extends AbstractTypeExtension
{
    private const string MESSAGE = 'yiggle_hive.commerce.validation.';

    public function __construct(
        private readonly TaxQuoter $taxes,
        private readonly TranslatorInterface $translator,
        private readonly FormPaymentSettingsRepositoryInterface $paymentSettings,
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
        if (! $step instanceof Step) {
            return;
        }
        $name = $this->taxIdField($step);
        if ($name === null) {
            return;
        }

        $sold = $this->paymentSettings->settingsFor($step->getForm())->getSupplyKind();
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($name, $sold): void {
            $form = $event->getForm();
            if (! $form->has($name)) {
                return;
            }
            $field = $form->get($name);
            $answer = $field->getData();
            if (! \is_string($answer) || trim($answer) === '' || ! $field->isValid()) {
                return;
            }

            $error = match ($this->taxes->checkTaxId($answer, $sold)?->check) {
                null => 'tax_id_format',
                TaxIdCheck::NotRegistered => 'tax_id_unknown',
                default => null,
            };
            if ($error !== null) {
                $field->addError(new FormError($this->translator->trans(self::MESSAGE . $error, [], 'yiggle_hive')));
            }
        });
    }

    private function taxIdField(Step $step): ?string
    {
        foreach ($step->getStepFields() as $stepField) {
            $field = $stepField->getField();
            if (FieldRole::fromConfig($field->getConfig()['role'] ?? null) === FieldRole::TaxId && FieldRole::TaxId->fitsType($field->getType())) {
                return $field->getName();
            }
        }

        return null;
    }
}
