<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Security;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\SecurityBundle\Entity\AccessControl;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;

/**
 * Sulu's object permissions on the configured form class, stored in its `se_access_controls` table.
 *
 * @internal
 */
final readonly class SuluFormAccess implements FormAccessInterface
{
    public function __construct(
        private SecurityCheckerInterface $securityChecker,
        private EntityManagerInterface $entityManager,
        #[Autowire(param: 'yiggle_form_wizard.model.form.class')]
        private string $formClass,
    ) {
    }

    #[\Override]
    public function isGranted(string $formUuid, string $securityContext, string $permission): bool
    {
        return $this->securityChecker->hasPermission(
            new SecurityCondition($securityContext, null, $this->formClass, $formUuid),
            $permission,
        );
    }

    #[\Override]
    public function deniedFormUuids(string $securityContext, string $permission): array
    {
        return array_values(array_filter(
            $this->restrictedFormUuids(),
            fn (string $uuid): bool => ! $this->isGranted($uuid, $securityContext, $permission),
        ));
    }

    /**
     * @return list<string>
     */
    private function restrictedFormUuids(): array
    {
        /** @var list<string> $uuids */
        $uuids = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT accessControl.entityId')
            ->from(AccessControl::class, 'accessControl')
            ->where('accessControl.entityClass = :class')
            ->setParameter('class', $this->formClass)
            ->getQuery()
            ->getSingleColumnResult();

        return $uuids;
    }
}
