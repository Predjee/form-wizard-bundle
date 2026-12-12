<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Admin;

use Yiggle\Hive\Form\Domain\Model\RenderVariant;

/**
 * @internal
 */
final readonly class RenderVariantProviderValuesProvider
{
    /**
     * @return array<int<0, max>, array<string, string>>
     */
    public function getValues(): array
    {
        $renderVariants = RenderVariant::cases();
        $values = [];
        foreach ($renderVariants as $renderVariant) {
            $values[] = [
                'name' => RenderVariant::tryFrom($renderVariant->value)->value,
                'title' => ucfirst(RenderVariant::tryFrom($renderVariant->value)->value),
            ];
        }
        return $values;
    }
}
