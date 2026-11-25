<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Upload\Application\Download;

/**
 * @internal
 */
interface FileDownloadUrlGeneratorInterface
{
    /**
     * Absolute admin URL to download a submitted file; only admins with access to submissions can open it.
     *
     * @param string|null $origin scheme and host to use, e.g. when generating outside a request
     */
    public function generate(string $submissionUuid, string $fileId, ?string $origin = null): ?string;
}
