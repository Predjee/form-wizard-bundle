<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadataLoaderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;

/**
 * Serves every admin form that is not a settings tab from its AdminFormInterface service (ADR 016). Runs before
 * Sulu's XML loader, so an XML file with the same key is never read.
 *
 * @internal
 */
#[AutoconfigureTag('sulu_admin.form_metadata_loader', [
    'priority' => 64,
])]
final readonly class AdminFormMetadataLoader implements FormMetadataLoaderInterface
{
    /**
     * @param ServiceLocator<AdminFormInterface> $forms
     */
    public function __construct(
        #[AutowireLocator(AdminFormInterface::TAG, defaultIndexMethod: 'key')]
        private ServiceLocator $forms,
        private SettingsMetadataFactory $factory,
        private FormSchema $schema,
    ) {
    }

    #[\Override]
    public function getMetadata(string $key, string $locale, array $metadataOptions = []): ?FormMetadata
    {
        if (! $this->forms->has($key)) {
            return null;
        }

        $builder = new AdminFormBuilder();
        $this->forms->get($key)->build($builder);
        $form = $this->factory->form($builder, $key, $locale);
        $this->schema->apply($form);

        return $form;
    }
}
