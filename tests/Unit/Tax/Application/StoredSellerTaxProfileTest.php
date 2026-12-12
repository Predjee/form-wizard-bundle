<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Tax\Application;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Application\StoredSellerTaxProfile;

final class StoredSellerTaxProfileTest extends TestCase
{
    public function testWithoutShopSettingsTheSellerIsDutchAndChargesVat(): void
    {
        $seller = new StoredSellerTaxProfile($this->repository(null));

        self::assertSame('NL', $seller->getJurisdiction()->code());
        self::assertTrue($seller->chargesTax());
    }

    public function testTheSavedSettingsDecide(): void
    {
        $settings = new ShopSettings();
        $settings->changeCountry(TaxJurisdiction::country('FR'), null);
        $settings->changeTaxStatus(false);

        $seller = new StoredSellerTaxProfile($this->repository($settings));

        self::assertSame('FR', $seller->getJurisdiction()->code());
        self::assertFalse($seller->chargesTax());
    }

    private function repository(?ShopSettings $settings): ShopSettingsRepositoryInterface
    {
        return new readonly class($settings) implements ShopSettingsRepositoryInterface {
            public function __construct(
                private ?ShopSettings $settings,
            ) {
            }

            public function find(): ?ShopSettings
            {
                return $this->settings;
            }

            public function add(ShopSettings $settings): void
            {
            }
        };
    }
}
