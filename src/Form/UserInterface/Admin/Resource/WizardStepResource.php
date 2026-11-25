<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\UserInterface\Admin\Resource;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;

/**
 * @internal
 */
final readonly class WizardStepResource
{
    /**
     * @param WizardStepFieldResource[] $fields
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

    public static function fromEntity(WizardStep $step): self
    {
        return new self(
            id: $step->getUuid(),
            type: 'step',
            title: $step->getTitle(),
            fields: array_map(
                WizardStepFieldResource::fromEntity(...),
                $step->getStepFields()
            ),
            stepInstruction: $step->getStepInstruction(),
            conditions: $step->getConditions()?->toArray(),
        );
    }
}
