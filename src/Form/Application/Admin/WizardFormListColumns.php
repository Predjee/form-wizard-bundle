<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * @internal
 */
final readonly class WizardFormListColumns
{
    /**
     * @param iterable<WizardFormListColumnInterface> $columns
     */
    public function __construct(
        #[AutowireIterator(WizardFormListColumnInterface::TAG)]
        private iterable $columns = [],
    ) {
    }

    /**
     * @return array<string, scalar|null>
     */
    public function for(WizardFormInterface $form): array
    {
        $fields = [];
        foreach ($this->columns as $column) {
            $fields = [...$fields, ...$column->columns($form)];
        }

        return $fields;
    }
}
