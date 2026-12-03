<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Events;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;

/**
 * Deletes the uploaded files of removed submissions only after the flush succeeded, so a failing delete leaves a
 * submission with its files instead of without them.
 *
 * @internal
 */
#[AsDoctrineListener(event: Events::preFlush)]
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
#[AsDoctrineListener(event: Events::onClear)]
final class RemoveSubmissionFilesListener
{
    /**
     * @var array<string, true>
     */
    private array $removed = [];

    public function __construct(
        private readonly WizardFileStorageInterface $files,
    ) {
    }

    public function preFlush(): void
    {
        $this->removed = [];
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $submission = $args->getObject();
        if ($submission instanceof WizardSubmissionInterface) {
            $this->removed[$submission->getUuid()] = true;
        }
    }

    public function postFlush(): void
    {
        $removed = array_keys($this->removed);
        $this->removed = [];

        foreach ($removed as $uuid) {
            $this->files->deleteSubmissionFiles($uuid);
        }
    }

    public function onClear(): void
    {
        $this->removed = [];
    }
}
