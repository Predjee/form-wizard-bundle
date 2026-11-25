<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller;

use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\FieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\ListBuilderInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\RestHelperInterface;

/**
 * Stand-in for the Sulu list services, which the minimal test kernel does not boot.
 */
final class UnavailableListServices implements FieldDescriptorFactoryInterface, DoctrineListBuilderFactoryInterface, RestHelperInterface
{
    public function getFieldDescriptors(string $listKey): never
    {
        throw new \LogicException('Sulu list services are not available in tests.');
    }

    public function excludeCaseFieldDescriptor(FieldDescriptorInterface $fieldDescriptor, string $entityName): never
    {
        throw new \LogicException('Sulu list services are not available in tests.');
    }

    public function create($entityName): never
    {
        throw new \LogicException('Sulu list services are not available in tests.');
    }

    /**
     * @param array<mixed> $fieldDescriptors
     */
    public function initializeListBuilder(ListBuilderInterface $listBuilder, array $fieldDescriptors): never
    {
        throw new \LogicException('Sulu list services are not available in tests.');
    }

    /**
     * @param iterable<mixed> $entities
     * @param array<mixed> $requestEntities
     */
    public function processSubEntities($entities, array $requestEntities, callable $get, ?callable $add = null, ?callable $update = null, ?callable $delete = null): never
    {
        throw new \LogicException('Sulu list services are not available in tests.');
    }
}
