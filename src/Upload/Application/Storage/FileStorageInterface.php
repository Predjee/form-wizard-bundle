<?php

declare(strict_types=1);

namespace Yiggle\Hive\Upload\Application\Storage;

/**
 * Uploads live outside the webroot: temporary while the form is filled in, then per submission.
 *
 * @internal
 */
interface FileStorageInterface
{
    public function storeTemporary(string $id, string $sourcePath): void;

    public function hasTemporary(string $id): bool;

    public function moveToSubmission(string $id, string $submissionUuid): bool;

    /**
     * @return resource|null
     */
    public function readStream(string $submissionUuid, string $id);

    public function purgeTemporary(\DateTimeImmutable $before): int;

    public function deleteSubmissionFiles(string $submissionUuid): void;
}
