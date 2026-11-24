<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Upload\Infrastructure\Flysystem;

use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\StorageAttributes;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;
use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

/**
 * @internal
 */
final readonly class FlysystemWizardFileStorage implements WizardFileStorageInterface
{
    private const string TEMPORARY = 'tmp';

    private const string SUBMISSIONS = 'submissions';

    public function __construct(
        #[Autowire(service: 'yiggle_form_wizard.uploads.filesystem')]
        private FilesystemOperator $filesystem,
    ) {
    }

    public function storeTemporary(string $id, string $sourcePath): void
    {
        $stream = fopen($sourcePath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('The uploaded file could not be read.');
        }

        try {
            $this->filesystem->writeStream($this->temporaryPath($id), $stream);
        } finally {
            if (\is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function hasTemporary(string $id): bool
    {
        return $this->filesystem->fileExists($this->temporaryPath($id));
    }

    public function moveToSubmission(string $id, string $submissionUuid): bool
    {
        if (! $this->hasTemporary($id)) {
            return false;
        }

        $this->filesystem->move($this->temporaryPath($id), $this->submissionPath($submissionUuid, $id));

        return true;
    }

    public function readStream(string $submissionUuid, string $id)
    {
        try {
            return $this->filesystem->readStream($this->submissionPath($submissionUuid, $id));
        } catch (FilesystemException) {
            return null;
        }
    }

    public function purgeTemporary(\DateTimeImmutable $before): int
    {
        $deleted = 0;
        foreach ($this->filesystem->listContents(self::TEMPORARY, false) as $item) {
            if ($item->isFile() && ($item->lastModified() ?? 0) < $before->getTimestamp()) {
                /** @var StorageAttributes $item */
                $this->filesystem->delete($item->path());
                ++$deleted;
            }
        }

        return $deleted;
    }

    public function deleteSubmissionFiles(string $submissionUuid): void
    {
        if (preg_match('/^[A-Za-z0-9-]{1,64}$/D', $submissionUuid) !== 1) {
            throw new \InvalidArgumentException('Invalid submission id.');
        }

        $this->filesystem->deleteDirectory(self::SUBMISSIONS . '/' . $submissionUuid);
    }

    private function temporaryPath(string $id): string
    {
        return self::TEMPORARY . '/' . $this->checkedId($id);
    }

    private function submissionPath(string $submissionUuid, string $id): string
    {
        if (preg_match('/^[A-Za-z0-9-]{1,64}$/D', $submissionUuid) !== 1) {
            throw new \InvalidArgumentException('Invalid submission id.');
        }

        return self::SUBMISSIONS . '/' . $submissionUuid . '/' . $this->checkedId($id);
    }

    // Ids become paths, so only the random ids we hand out are accepted.
    private function checkedId(string $id): string
    {
        if (preg_match(FileReference::ID_PATTERN, $id) !== 1) {
            throw new \InvalidArgumentException('Invalid file id.');
        }

        return $id;
    }
}
