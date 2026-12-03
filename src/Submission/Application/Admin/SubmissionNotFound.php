<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

/**
 * Thrown when an admin write addresses a submission that does not exist.
 *
 * @internal
 */
final class SubmissionNotFound extends \RuntimeException
{
    public static function withUuid(string $uuid): self
    {
        return new self(\sprintf('Submission "%s" not found.', $uuid));
    }
}
