<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\VatNumberCheck;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;

/**
 * Checks a customer's VAT number in the EU VAT register when the shop settings ask for it; otherwise its format is all
 * that counts.
 *
 * @internal
 */
final readonly class VatNumberVerifier
{
    public function __construct(
        private ShopSettingsRepositoryInterface $settings,
        private VatNumberRegistryInterface $registry,
    ) {
    }

    /**
     * How far the number is checked, or null when the register does not know it.
     */
    public function verify(VatNumber $number): ?VatNumberCheck
    {
        if ($this->settings->find()?->checksVatNumbers() !== true) {
            return VatNumberCheck::FormatOnly;
        }

        return match ($this->registry->lookup($number)) {
            VatNumberRegistration::Registered => VatNumberCheck::Confirmed,
            VatNumberRegistration::NotRegistered => null,
            VatNumberRegistration::Unknown => VatNumberCheck::Pending,
        };
    }
}
