<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * The payment setup of one form, owned by Commerce so the form itself knows nothing about payments.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_form_payment_settings')]
final class FormPaymentSettings
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: Form::class)]
        #[ORM\JoinColumn(name: 'form_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private Form $form,
        #[ORM\Embedded(class: PaymentSettings::class, columnPrefix: false)]
        private PaymentSettings $settings = new PaymentSettings()
    ) {
    }

    public function getForm(): FormInterface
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
