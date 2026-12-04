<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;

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
