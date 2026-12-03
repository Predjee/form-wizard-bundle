<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SchemaMetadataProvider;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The only class that touches Sulu's @internal SchemaMetadataProvider (see "Sulu internals we rely on" in
 * docs/developer/architecture.md).
 *
 * @internal
 */
final readonly class FormSchema
{
    public function __construct(
        #[Autowire(service: 'sulu_admin.schema_metadata_provider')]
        private SchemaMetadataProvider $schema,
    ) {
    }

    public function apply(FormMetadata $form): void
    {
        $form->setSchema($this->schema->getMetadata(array_values($form->getItems())));
    }
}
