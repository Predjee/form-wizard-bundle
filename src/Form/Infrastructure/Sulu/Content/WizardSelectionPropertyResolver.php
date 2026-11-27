<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Content;

use Sulu\Content\Application\ContentResolver\Value\ContentView;
use Sulu\Content\Application\PropertyResolver\Resolver\PropertyResolverInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;

/**
 * @internal
 */
final readonly class WizardSelectionPropertyResolver implements PropertyResolverInterface
{
    #[\Override]
    public function resolve(mixed $data, string $locale, array $params = []): ContentView
    {
        if (! \is_string($data) || $data === '') {
            return ContentView::create(null, [
                'id' => null,
            ]);
        }

        // The reference lets Sulu's page/snippet/article refreshers record where a form is used (ADR 004).
        return ContentView::createResolvableWithReferences(
            id: $data,
            resourceLoaderKey: WizardResourceLoader::RESOURCE_LOADER_KEY,
            resourceKey: FormAdminKeys::RESOURCE_KEY,
            view: [
                'id' => $data,
            ],
        );
    }

    #[\Override]
    public static function getType(): string
    {
        return 'single_wizard_selection';
    }
}
