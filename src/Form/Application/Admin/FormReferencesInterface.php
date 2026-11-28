<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

/**
 * The content that embeds a form (ADR 004).
 *
 * @internal
 */
interface FormReferencesInterface
{
    /**
     * One entry per referencing resource.
     *
     * @return list<array{id: string, resourceKey: string, title: string}>
     */
    public function referencingResources(string $formId): array;
}
