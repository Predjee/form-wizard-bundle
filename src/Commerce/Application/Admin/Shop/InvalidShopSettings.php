<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop;

/**
 * A shop setting the admin cannot store; the message is an `admin` translation key, the property the setting.
 *
 * @internal
 */
final class InvalidShopSettings extends \InvalidArgumentException
{
    private function __construct(
        string $message,
        public readonly string $property,
    ) {
        parent::__construct($message);
    }

    public static function for(string $property, string $translationKey): self
    {
        return new self($translationKey, $property);
    }
}
