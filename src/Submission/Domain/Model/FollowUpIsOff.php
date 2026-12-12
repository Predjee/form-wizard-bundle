<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

/**
 * A submission of a form without follow-up has no handled state to change.
 *
 * @internal
 */
final class FollowUpIsOff extends \DomainException
{
    public static function forForm(string $formUuid): self
    {
        return new self(\sprintf('Form "%s" does not follow up its submissions.', $formUuid));
    }
}
