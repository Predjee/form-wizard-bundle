<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Upload\Application\Storage;

/**
 * Stores uploads outside the webroot: first as temporary files while the form is being filled in,
 * then per submission.
 *
 * @internal
 */
interface WizardFileStorageInterface
{
    public function storeTemporary(string $id, string $sourcePath): void;

    public function hasTemporary(string $id): bool;

    /**
     * Moves a temporary file to the submission; returns false when the temporary file is gone.
     */
    public function moveToSubmission(string $id, string $submissionUuid): bool;

    /**
     * @return resource|null
     */
    public function readStream(string $submissionUuid, string $id);

    /**
     * Deletes temporary files last changed before the given moment; returns how many were deleted.
     */
    public function purgeTemporary(\DateTimeImmutable $before): int;

    /**
     * Deletes every stored file of a submission (retention or erasure request).
     */
    public function deleteSubmissionFiles(string $submissionUuid): void;
}
