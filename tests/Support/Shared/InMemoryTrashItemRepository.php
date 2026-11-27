<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Shared;

use Sulu\Bundle\TrashBundle\Domain\Model\TrashItem;
use Sulu\Bundle\TrashBundle\Domain\Model\TrashItemInterface;
use Sulu\Bundle\TrashBundle\Domain\Repository\TrashItemRepositoryInterface;

/**
 * Stands in for Sulu's Doctrine trash repository: the test kernel does not load SuluTrashBundle, but runs its
 * TrashManager against the bundle's trash item handlers.
 */
final class InMemoryTrashItemRepository implements TrashItemRepositoryInterface
{
    /**
     * @var array<int, TrashItemInterface>
     */
    public array $items = [];

    private int $nextId = 1;

    public function create(
        string $resourceKey,
        string $resourceId,
        $resourceTitle,
        array $restoreData,
        ?string $restoreType,
        array $restoreOptions,
        ?string $resourceSecurityContext,
        ?string $resourceSecurityObjectType,
        ?string $resourceSecurityObjectId,
    ): TrashItemInterface {
        $trashItem = (new TrashItem())
            ->setResourceKey($resourceKey)
            ->setResourceId($resourceId)
            ->setRestoreData($restoreData)
            ->setRestoreType($restoreType)
            ->setRestoreOptions($restoreOptions)
            ->setResourceSecurityContext($resourceSecurityContext)
            ->setResourceSecurityObjectType($resourceSecurityObjectType)
            ->setResourceSecurityObjectId($resourceSecurityObjectId);

        if (\is_string($resourceTitle)) {
            $trashItem->setResourceTitle($resourceTitle);
        } else {
            foreach ($resourceTitle as $locale => $title) {
                $trashItem->setResourceTitle($title, $locale);
            }
        }

        return $trashItem;
    }

    public function add(TrashItemInterface $trashItem): void
    {
        $id = $this->nextId++;
        (new \ReflectionProperty(TrashItem::class, 'id'))->setValue($trashItem, $id);
        $this->items[$id] = $trashItem;
    }

    public function remove(TrashItemInterface $trashItem): void
    {
        unset($this->items[$trashItem->getId()]);
    }

    public function findOneBy(array $criteria): ?TrashItemInterface
    {
        foreach ($this->items as $trashItem) {
            if (($criteria['resourceKey'] ?? $trashItem->getResourceKey()) === $trashItem->getResourceKey()
                && ($criteria['resourceId'] ?? $trashItem->getResourceId()) === $trashItem->getResourceId()) {
                return $trashItem;
            }
        }

        return null;
    }

    public function getOneBy(array $criteria): TrashItemInterface
    {
        return $this->findOneBy($criteria) ?? throw new \LogicException('No trash item matches the criteria.');
    }
}
