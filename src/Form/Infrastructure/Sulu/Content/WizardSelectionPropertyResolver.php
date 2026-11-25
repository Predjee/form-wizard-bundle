<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Content;

use Sulu\Content\Application\ContentResolver\Value\ContentView;
use Sulu\Content\Application\PropertyResolver\Resolver\PropertyResolverInterface;

/**
 * @internal
 */
final readonly class WizardSelectionPropertyResolver implements PropertyResolverInterface
{
    #[\Override]
    public function resolve(mixed $data, string $locale, array $params = []): ContentView
    {
        if ($data === null || $data === '') {
            return ContentView::create(null, [
                'id' => null,
            ]);
        }

        $resourceLoaderKey = WizardResourceLoader::RESOURCE_LOADER_KEY;

        return ContentView::createResolvable(
            $data,
            $resourceLoaderKey,
            [
                'id' => $data,
            ]
        );
    }

    #[\Override]
    public static function getType(): string
    {
        return 'single_wizard_selection';
    }
}
