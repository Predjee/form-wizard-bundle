<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension;

use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * A host's own field type whose config keys (`acme`, `stars`) the bundle and its admin do not know.
 */
#[AsWizardFieldType(self::KEY)]
final class RatingFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PriceAwareFieldTypeHandlerInterface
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
    public function calculatePriceInCents(array $config, mixed $value): int
    {
        $acme = $config['acme'] ?? null;
        $centsPerStar = \is_array($acme) && \is_int($acme['centsPerStar'] ?? null) ? $acme['centsPerStar'] : 0;

        return \is_numeric($value) ? (int) $value * $centsPerStar : 0;
    }

    #[\Override]
    public function getReceiptDescription(array $config, mixed $value): ?string
    {
        return \is_numeric($value) ? $value . ' stars' : null;
    }
}
