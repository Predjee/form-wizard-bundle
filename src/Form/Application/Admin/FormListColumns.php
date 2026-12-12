<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * @internal
 */
final readonly class FormListColumns
{
    /**
     * @param iterable<FormListColumnInterface> $columns
     */
    public function __construct(
        #[AutowireIterator(FormListColumnInterface::TAG)]
        private iterable $columns = [],
    ) {
    }

    /**
     * @return array<string, scalar|null>
     */
    public function for(FormInterface $form): array
    {
        $fields = [];
        foreach ($this->columns as $column) {
            $fields = [...$fields, ...$column->columns($form)];
        }

        return $fields;
    }
}
