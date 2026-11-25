<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Message;

/**
 * @internal
 */
final readonly class SendStatusMail
{
    public function __construct(
        public string $submissionUuid,
        public string $type,
    ) {
    }
}
