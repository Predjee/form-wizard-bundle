<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\FieldType;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Yiggle\Hive\Pricing\Domain\FieldType\FieldPriceInterface;

/**
 * The price parts of field types by key; a field type without one costs nothing.
 *
 * @internal
 */
final readonly class FieldPriceRegistry
{
    /**
     * @param ServiceProviderInterface<FieldPriceInterface> $prices
     */
    public function __construct(
        #[AutowireLocator(FieldPriceInterface::FIELD_PRICE_TAG, indexAttribute: 'key')]
        private ServiceProviderInterface $prices,
    ) {
    }

    public function of(string $fieldType): ?FieldPriceInterface
    {
        return $this->prices->has($fieldType) ? $this->prices->get($fieldType) : null;
    }

    public function prices(string $fieldType): bool
    {
        return $this->prices->has($fieldType);
    }
}
