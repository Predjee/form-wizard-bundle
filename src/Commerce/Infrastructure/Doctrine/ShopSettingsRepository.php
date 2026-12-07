<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\Hive\Commerce\Domain\Model\ShopSettings;
use Yiggle\Hive\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;

/**
 * @internal
 */
final readonly class ShopSettingsRepository implements ShopSettingsRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[\Override]
    public function find(): ?ShopSettings
    {
        return $this->entityManager->find(ShopSettings::class, ShopSettings::ID);
    }

    #[\Override]
    public function add(ShopSettings $settings): void
    {
        $this->entityManager->persist($settings);
    }
}
