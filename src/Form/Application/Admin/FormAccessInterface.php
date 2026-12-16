<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

/**
 * A form without permissions of its own follows the security context; one with them restricts every context to what the
 * editor's roles may do on it.
 *
 * @internal
 */
interface FormAccessInterface
{
    public function isGranted(string $formUuid, string $securityContext, string $permission): bool;

    /**
     * For list queries.
     *
     * @return list<string>
     */
    public function deniedFormUuids(string $securityContext, string $permission): array;
}
