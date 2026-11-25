<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * The payment setup of one form, owned by Commerce so the form itself knows nothing about payments.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_form_payment_settings')]
class FormPaymentSettings
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: WizardFormInterface::class)]
        #[ORM\JoinColumn(name: 'form_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private WizardFormInterface $form,
        #[ORM\Embedded(class: PaymentSettings::class, columnPrefix: false)]
        private PaymentSettings $settings = new PaymentSettings()
    ) {
    }

    public function getForm(): WizardFormInterface
    {
        return $this->form;
    }

    public function getSettings(): PaymentSettings
    {
        return $this->settings;
    }

    public function change(PaymentSettings $settings): void
    {
        $this->settings = $settings;
    }
}
