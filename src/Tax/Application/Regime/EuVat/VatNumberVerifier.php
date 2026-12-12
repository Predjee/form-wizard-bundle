<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\EuVat;

use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Tax\Domain\Model\TaxIdCheck;
use Yiggle\Hive\Tax\Domain\Model\VatNumber;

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

    public function verify(VatNumber $number): TaxIdCheck
    {
        if ($this->settings->find()?->checksVatNumbers() !== true) {
            return TaxIdCheck::FormatOnly;
        }

        return match ($this->registry->lookup($number)) {
            VatNumberRegistration::Registered => TaxIdCheck::Verified,
            VatNumberRegistration::NotRegistered => TaxIdCheck::NotRegistered,
            VatNumberRegistration::Unknown => TaxIdCheck::Unavailable,
        };
    }
}
