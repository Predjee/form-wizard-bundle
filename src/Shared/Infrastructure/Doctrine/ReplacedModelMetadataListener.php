<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine;

use Doctrine\ORM\Event\LoadClassMetadataEventArgs;

/**
 * Unmaps the bundle's default entity of an aggregate root a host replaced with its own model, so the two do
 * not both map the same table. Only registered when a model is replaced.
 *
 * @internal
 */
final readonly class ReplacedModelMetadataListener
{
    /**
     * @param list<class-string> $replacedClasses
     */
    public function __construct(
        private array $replacedClasses,
    ) {
    }

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        if (\in_array($metadata->getName(), $this->replacedClasses, true)) {
            $metadata->isMappedSuperclass = true;
        }
    }
}
