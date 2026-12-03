<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * An admin change to a submission, written to Sulu's activity log (ADR 004). Not a bundle domain event (ADR 002):
 * it is collected by the admin message handlers and dispatched by Sulu after the flush.
 *
 * @internal
 */
abstract class SubmissionActivityEvent extends DomainEvent
{
    public function __construct(
        private readonly string $submissionUuid,
        private readonly string $formTitle,
    ) {
        parent::__construct();
    }

    public function getResourceKey(): string
    {
        return SubmissionAdminKeys::RESOURCE_KEY;
    }

    public function getResourceId(): string
    {
        return $this->submissionUuid;
    }

    public function getResourceTitle(): ?string
    {
        return $this->formTitle;
    }

    public function getResourceSecurityContext(): ?string
    {
        return SubmissionAdminKeys::SECURITY_CONTEXT;
    }
}
