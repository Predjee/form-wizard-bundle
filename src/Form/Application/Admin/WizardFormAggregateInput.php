<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The form editor's own part of the admin payload; the settings sections read the rest from the raw request
 * (ADR 016).
 *
 * @internal
 */
final readonly class WizardFormAggregateInput
{
    /**
     * @param WizardStepInput[]|null $steps
     */
    public function __construct(
        public ?string $id = null,
        #[Assert\NotBlank]
        public string $title = '',
        #[Assert\Valid]
        public ?array $steps = null,
        public ?int $revision = null,
    ) {
    }
}
