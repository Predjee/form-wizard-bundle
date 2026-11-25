<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Composition;

use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

/**
 * Transport-neutral mail content: the mailer adds receivers, reads the attachments and sends it.
 *
 * @internal
 */
final readonly class ComposedMail
{
    /**
     * @param array<string, mixed> $context template context
     * @param list<FileReference> $attachments uploaded files to attach
     */
    public function __construct(
        public string $fromEmail,
        public string $fromName,
        public string $subject,
        public string $htmlTemplate,
        public string $textTemplate,
        public array $context,
        public array $attachments = [],
    ) {
    }
}
