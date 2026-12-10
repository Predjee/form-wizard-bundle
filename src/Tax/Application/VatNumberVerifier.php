<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application;

use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Tax\Domain\Model\VatNumber;
use Yiggle\Hive\Tax\Domain\Model\VatNumberCheck;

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
