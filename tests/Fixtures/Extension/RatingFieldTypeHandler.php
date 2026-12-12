<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension;

use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Pricing\Domain\FieldType\FieldPriceInterface;
use Yiggle\Hive\Pricing\Domain\FieldType\PriceItem;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

/**
 * A host's own field type whose config keys (`acme`, `stars`) the bundle and its admin do not know, priced by the
 * same class.
 */
#[AsFieldType(self::KEY)]
final class RatingFieldTypeHandler extends AbstractFieldTypeHandler implements WebsiteFieldTypeInterface, FieldPriceInterface
{
    public const string KEY = 'acme_rating';

    #[\Override]
    public function getSymfonyType(): string
    {
        return IntegerType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [[
            'name' => 'stars',
            'type' => 'number',
            'meta' => [
                'title' => 'Stars',
            ],
        ]];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        return [];
    }

    #[\Override]
    public function priceItems(array $config, mixed $value, Currency $currency): array
    {
        $acme = $config['acme'] ?? null;
        $centsPerStar = \is_array($acme) && \is_int($acme['centsPerStar'] ?? null) ? $acme['centsPerStar'] : 0;
        $stars = \is_numeric($value) ? (int) $value : 0;

        return $stars > 0 && $centsPerStar > 0 ? [new PriceItem($stars, $centsPerStar, description: $this->receiptDescription($config, $value, $currency))] : [];
    }

    #[\Override]
    public function receiptDescription(array $config, mixed $value, Currency $currency): ?string
    {
        return \is_numeric($value) ? $value . ' stars' : null;
    }

    #[\Override]
    public function triggersReceiptUpdate(array $config): bool
    {
        return true;
    }
}
