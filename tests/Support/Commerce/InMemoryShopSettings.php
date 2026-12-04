<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;

final class InMemoryShopSettings implements ShopSettingsRepositoryInterface
{
    public function __construct(
        private ?ShopSettings $settings = null,
    ) {
    }

    public static function checkingVatNumbers(): self
    {
        $settings = new ShopSettings();
        $settings->changeVatNumberCheck(true);

        return new self($settings);
    }

    #[\Override]
    public function find(): ?ShopSettings
    {
        return $this->settings;
    }

    #[\Override]
    public function add(ShopSettings $settings): void
    {
        $this->settings = $settings;
    }
}
