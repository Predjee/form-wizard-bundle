<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Reference;

use Sulu\Bundle\ReferenceBundle\Domain\Repository\ReferenceRepositoryInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormReferencesInterface;

/**
 * As recorded by Sulu's reference refreshers from the `single_hive_form_selection` property; without
 * SuluReferenceBundle the list is empty.
 *
 * @internal
 */
final readonly class FormReferences implements FormReferencesInterface
{
    public function __construct(
        private ?ReferenceRepositoryInterface $references = null,
    ) {
    }

    /**
     * Sulu stores a reference per locale and stage; they fold into one entry per resource.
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
