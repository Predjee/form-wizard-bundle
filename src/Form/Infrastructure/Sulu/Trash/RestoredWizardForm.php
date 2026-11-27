<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Trash;

/**
 * What Sulu's trash controller serializes after a restore: only the id its restore configuration maps to the edit
 * view, instead of the whole form with its steps and fields.
 *
 * @internal
 */
final readonly class RestoredWizardForm
{
    public function __construct(
        public string $id,
    ) {
    }
}
