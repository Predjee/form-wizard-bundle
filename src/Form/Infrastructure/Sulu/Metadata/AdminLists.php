<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadata;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadataLoaderInterface;
use Sulu\Component\Rest\ListBuilder\FieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;

/**
 * Serves every admin list from its AdminListInterface service (ADR 016): the columns to the admin, and the field
 * descriptors to a controller that reads the list with Sulu's list builder. Runs before Sulu's XML loader, so an
 * XML file with the same key is never read.
 *
 * @internal
 */
#[AutoconfigureTag('sulu_admin.list_metadata_loader', [
    'priority' => 64,
])]
final readonly class AdminLists implements ListMetadataLoaderInterface, FieldDescriptorFactoryInterface
{
    /**
     * @param ServiceLocator<AdminListInterface> $lists
     */
    public function __construct(
        #[AutowireLocator(AdminListInterface::TAG, defaultIndexMethod: 'key')]
        private ServiceLocator $lists,
        private AdminListMetadataFactory $factory,
    ) {
    }

    /**
     * @param array<mixed> $metadataOptions
     */
    #[\Override]
    public function getMetadata(string $key, string $locale, array $metadataOptions = []): ?ListMetadata
    {
        $builder = $this->build($key);

        return $builder === null ? null : $this->factory->metadata($builder, $locale);
    }

    /**
     * @return array<string, FieldDescriptorInterface>|null
     */
    #[\Override]
    public function getFieldDescriptors(string $listKey): ?array
    {
        $builder = $this->build($listKey);

        return $builder === null ? null : $this->factory->fieldDescriptors($builder);
    }

    /**
     * The lists have no case columns.
     */
    #[\Override]
    public function excludeCaseFieldDescriptor(FieldDescriptorInterface $fieldDescriptor, string $entityName): FieldDescriptorInterface
    {
        return $fieldDescriptor;
    }

    private function build(string $key): ?AdminListBuilder
    {
        if (! $this->lists->has($key)) {
            return null;
        }

        $builder = new AdminListBuilder();
        $this->lists->get($key)->build($builder);

        return $builder;
    }
}
