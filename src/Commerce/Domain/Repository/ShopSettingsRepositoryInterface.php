<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;

/**
 * @internal
 */
interface ShopSettingsRepositoryInterface
{
    /**
     * Null until an administrator saved the shop settings once.
     */
    public function find(): ?ShopSettings;

    public function add(ShopSettings $settings): void;
}
