<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Completion;

/**
 * @internal This class is not part of the public API.
 */
final readonly class CompleteWizardResult
{
    public function __construct(
        public string $submissionId,
        public ?string $redirectUrl,
    ) {
    }

    public function requiresRedirect(): bool
    {
        return $this->redirectUrl !== null && $this->redirectUrl !== '';
    }
}
