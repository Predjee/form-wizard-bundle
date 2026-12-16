<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

/**
 * @internal
 */
interface FormReferencesInterface
{
    /**
     * @return list<array{id: string, resourceKey: string, title: string}>
     */
    public function referencingResources(string $formId): array;
}
