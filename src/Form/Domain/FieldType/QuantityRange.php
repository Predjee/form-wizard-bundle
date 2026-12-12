<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Form\Domain\Model\FieldConfig;
use Yiggle\Hive\Shared\Domain\Types;

/**
 * The quantities a quantity field accepts, from its settings.
 *
 * @phpstan-import-type Config from Types
 *
 * @internal
 */
final readonly class QuantityRange
{
    /**
     * Upper bound when the editor sets no maximum, so a typo can never order thousands of items.
     */
    public const int DEFAULT_MAX = 100;

    private function __construct(
        public int $min,
        public int $max,
        public int $step,
    ) {
    }

    /**
     * @param Config $config
     */
    public static function of(array $config): self
    {
        $settings = FieldConfig::of($config);
        $min = max(0, $settings->int('minQuantity'));
        $max = max(1, $settings->int('maxQuantity', self::DEFAULT_MAX));

        return new self($min, max($min, $max), max(1, $settings->int('step', 1)));
    }

    public function accepts(int $quantity): bool
    {
        return $quantity >= $this->min && $quantity <= $this->max && ($quantity - $this->min) % $this->step === 0;
    }

    /**
     * The quantity an answer holds; zero when it holds none.
     */
    public static function quantityOf(mixed $value): int
    {
        return \is_int($value) || (\is_string($value) && ctype_digit($value)) ? (int) $value : 0;
    }
}
