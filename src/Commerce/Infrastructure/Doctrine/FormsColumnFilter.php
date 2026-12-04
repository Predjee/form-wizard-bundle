<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\ORM\QueryBuilder;

/**
 * Leaves out rows whose JSON `forms` list names one of the given forms. A `LIKE` on the encoded list, not a JSON
 * function, so it runs on every supported database; an empty list (valid for every form) never matches.
 *
 * @internal
 */
final class FormsColumnFilter
{
    /**
     * @param list<string> $formUuids
     */
    public static function exclude(QueryBuilder $qb, string $column, array $formUuids): void
    {
        foreach (array_values(array_unique($formUuids)) as $index => $formUuid) {
            $parameter = 'deniedForm' . $index;
            $qb->andWhere(\sprintf("%s NOT LIKE :%s ESCAPE '!'", $column, $parameter))
                ->setParameter($parameter, '%' . strtr(json_encode($formUuid, \JSON_THROW_ON_ERROR), [
                    '!' => '!!',
                    '%' => '!%',
                    '_' => '!_',
                ]) . '%');
        }
    }
}
