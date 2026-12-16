<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The settings sections read the rest from the raw request.
 *
 * @internal
 */
final readonly class FormAggregateInput
{
    /**
     * @param StepInput[]|null $steps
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
