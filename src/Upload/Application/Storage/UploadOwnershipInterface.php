<?php

declare(strict_types=1);

namespace Yiggle\Hive\Upload\Application\Storage;

use Yiggle\Hive\Upload\Domain\Model\FileReference;

/**
 * So a posted file id can only refer to the visitor's own upload.
 *
 * @internal
 */
interface UploadOwnershipInterface
{
    public function own(FileReference $file): void;

    public function get(string $id): ?FileReference;
}
