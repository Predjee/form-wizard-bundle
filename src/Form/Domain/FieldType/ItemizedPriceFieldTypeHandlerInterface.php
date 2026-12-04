<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

use Yiggle\FormWizardBundle\Shared\Domain\Types;

/**
 * A price field that tells what an answer consists of, so each item becomes its own receipt and order line with a
 * quantity, a unit price and the chosen option. Items come from the field's settings only: an option value or
 * quantity the settings do not allow yields no item. Fields without this interface give one line per answer.
 *
 * @phpstan-import-type Config from Types
 *
 * @api
 */
interface ItemizedPriceFieldTypeHandlerInterface extends PriceAwareFieldTypeHandlerInterface
{
    /**
     * @param Config $config
     * @return list<PriceItem> the items with a price; their totals add up to calculatePriceInCents()
     */
    public function priceItems(array $config, mixed $value): array;
}
