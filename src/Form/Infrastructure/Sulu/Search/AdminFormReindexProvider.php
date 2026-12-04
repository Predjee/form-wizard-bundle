<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Search;

use CmsIg\Seal\Reindex\ReindexConfig;
use CmsIg\Seal\Reindex\ReindexProviderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Domain\Model\BaseWizardForm;

/**
 * Feeds the forms into Sulu's admin search. Trashed forms are left out, so a reindex after trashing removes them.
 * Forms are not localised in the admin, so the documents carry no locale.
 *
 * @internal
 */
final readonly class AdminFormReindexProvider implements ReindexProviderInterface
{
    public const string INDEX = 'admin';

    /**
     * @param class-string<BaseWizardForm> $formClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $formClass,
    ) {
    }

    public static function identifier(string $formUuid): string
    {
        return FormAdminKeys::RESOURCE_KEY . '__' . $formUuid;
    }

    #[\Override]
    public static function getIndex(): string
    {
        return self::INDEX;
    }

    #[\Override]
    public function total(): ?int
    {
        $count = $this->activeForms()->select('COUNT(form.uuid)')->getQuery()->getSingleScalarResult();

        return is_numeric($count) ? (int) $count : null;
    }

    #[\Override]
    public function provide(ReindexConfig $reindexConfig): \Generator
    {
        $query = $this->activeForms()->select('form.uuid', 'form.title');

        $identifiers = $reindexConfig->getIdentifiers();
        if ($identifiers !== []) {
            $uuids = $this->formUuids($identifiers);
            if ($uuids === []) {
                return;
            }

            $query->andWhere('form.uuid IN (:uuids)')->setParameter('uuids', $uuids);
        }

        /** @var iterable<array{uuid: string, title: string}> $rows */
        $rows = $query->getQuery()->toIterable();
        foreach ($rows as $row) {
            yield [
                'id' => self::identifier($row['uuid']),
                'resourceKey' => FormAdminKeys::RESOURCE_KEY,
                'resourceId' => $row['uuid'],
                'title' => $row['title'],
                'securityContext' => FormAdminPermissions::SECURITY_CONTEXT,
            ];
        }
    }

    private function activeForms(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->from($this->formClass, 'form')
            ->where('form.trashedAt IS NULL');
    }

    /**
     * @param string[] $identifiers
     * @return list<string>
     */
    private function formUuids(array $identifiers): array
    {
        $prefix = self::identifier('');
        $uuids = [];
        foreach ($identifiers as $identifier) {
            if (str_starts_with($identifier, $prefix)) {
                $uuids[] = substr($identifier, \strlen($prefix));
            }
        }

        return $uuids;
    }
}
