<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\Tax;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\StoredSellerTaxProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;

final class StoredSellerTaxProfileTest extends TestCase
{
    public function testWithoutShopSettingsTheSellerIsDutchAndChargesVat(): void
    {
        $seller = new StoredSellerTaxProfile($this->repository(null));

        self::assertSame('NL', $seller->getCountry());
        self::assertTrue($seller->chargesVat());
    }

    public function testTheSavedSettingsDecide(): void
    {
        $settings = new ShopSettings();
        $settings->changeCountry('FR', null);
        $settings->changeVatStatus(false);

        $seller = new StoredSellerTaxProfile($this->repository($settings));

        self::assertSame('FR', $seller->getCountry());
        self::assertFalse($seller->chargesVat());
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
