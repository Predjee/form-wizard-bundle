<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\UserInterface\Admin\Resource;

use Yiggle\Hive\Form\Domain\Model\Step;

/**
 * @internal
 */
final readonly class StepResource
{
    /**
     * @param StepFieldResource[] $fields
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $title,
        public array $fields,
        public string $stepInstruction = '',
        /**
         * @var array<string, mixed>|null
         */
        public ?array $conditions = null,
    ) {
    }

    public static function fromEntity(Step $step): self
    {
        return new self(
            id: $step->getUuid(),
            type: 'step',
            title: $step->getTitle(),
            fields: array_map(
                StepFieldResource::fromEntity(...),
                $step->getStepFields()
            ),
            stepInstruction: $step->getStepInstruction(),
            conditions: $step->getConditions()?->toArray(),
        );
    }
}
