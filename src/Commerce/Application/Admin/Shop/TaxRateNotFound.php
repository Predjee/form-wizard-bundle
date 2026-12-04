<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop;

/**
 * @internal
 */
final class TaxRateNotFound extends \RuntimeException
{
    public static function withId(int $id): self
    {
        return new self(\sprintf('No VAT rate entry with id %d.', $id));
    }
}
