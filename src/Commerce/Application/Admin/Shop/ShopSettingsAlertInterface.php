<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop;

/**
 * Tells the shop's invoice address that a setting where money goes changed, so a change nobody made is noticed.
 *
 * @internal
 */
interface ShopSettingsAlertInterface
{
    /**
     * @param list<string>           $settings   names of the changed settings, such as `iban`
     * @param list<non-empty-string> $recipients
     */
    public function sensitiveSettingsChanged(array $settings, array $recipients): void;
}
