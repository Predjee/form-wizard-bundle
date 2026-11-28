<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Reference;

use Sulu\Bundle\ReferenceBundle\Domain\Repository\ReferenceRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormReferencesInterface;

/**
 * Lists the pages, snippets and articles that embed a form, as recorded by Sulu's reference refreshers from the
 * `single_wizard_selection` property (ADR 004). Without SuluReferenceBundle nothing is recorded and the list is empty.
 *
 * @internal
 */
final readonly class WizardFormReferences implements FormReferencesInterface
{
    public function __construct(
        private ?ReferenceRepositoryInterface $references = null,
    ) {
    }

    /**
     * Sulu stores a reference per locale and stage; they are folded into one entry per resource.
     */
    #[\Override]
    public function referencingResources(string $formId): array
    {
        if ($this->references === null) {
            return [];
        }

        $resources = [];
        $rows = $this->references->findFlatBy(
            [
                'resourceKey' => FormAdminKeys::RESOURCE_KEY,
                'resourceId' => $formId,
            ],
            [],
            ['referenceResourceKey', 'referenceResourceId', 'referenceTitle'],
            true,
        );

        foreach ($rows as $row) {
            if (! isset($row['referenceResourceKey'], $row['referenceResourceId'], $row['referenceTitle'])) {
                continue;
            }

            $resources[$row['referenceResourceKey'] . '::' . $row['referenceResourceId']] ??= [
                'id' => $row['referenceResourceId'],
                'resourceKey' => $row['referenceResourceKey'],
                'title' => $row['referenceTitle'],
            ];
        }

        return array_values($resources);
    }
}
