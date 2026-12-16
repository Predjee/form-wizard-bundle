<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * @internal
 */
final readonly class WebsiteFieldTypes
{
    /**
     * @param ServiceProviderInterface<WebsiteFieldTypeInterface> $parts
     */
    public function __construct(
        #[AutowireLocator(WebsiteFieldTypeInterface::TAG, indexAttribute: 'key')]
        private ServiceProviderInterface $parts,
    ) {
    }

    public function get(string $fieldType): WebsiteFieldTypeInterface
    {
        return $this->parts->get($fieldType);
    }
}
