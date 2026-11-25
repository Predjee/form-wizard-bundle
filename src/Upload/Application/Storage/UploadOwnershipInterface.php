<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Upload\Application\Storage;

use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

/**
 * Remembers which uploads belong to the current visitor, so a posted file id can only refer to their own upload.
 *
 * @internal
 */
interface UploadOwnershipInterface
{
    public function own(FileReference $file): void;

    public function get(string $id): ?FileReference;
}
