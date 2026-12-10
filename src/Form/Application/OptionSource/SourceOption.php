<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\OptionSource;

use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

/**
 * One option of a source. The unit price is in minor units of the currency of the form that uses it; a null tax category
 * falls back to the field's VAT setting. An item reference makes a chosen option reserve one unit of that item
 * through the host's availability.
 *
 * @api
 */
final readonly class SourceOption
{
    public const int MAX_LENGTH = 255;

    public function __construct(
        public string $value,
        public string $label,
        public int $unitMinor = 0,
        public ?TaxCategory $taxCategory = null,
        public ?string $itemReference = null,
        public ?SupplyKind $supplyKind = null,
    ) {
        foreach ([
            'value' => $value,
            'label' => $label,
            'item reference' => $itemReference ?? 'x',
        ] as $name => $text) {
            if (trim($text) === '' || \strlen($text) > self::MAX_LENGTH || preg_match('/[\x00-\x1F\x7F]/', $text) === 1) {
                throw new \InvalidArgumentException(\sprintf('An option\'s %s has 1 to %d printable characters.', $name, self::MAX_LENGTH));
            }
        }
        if ($unitMinor < 0) {
            throw new \InvalidArgumentException('An option\'s unit price is at least zero cents.');
        }
    }
}
