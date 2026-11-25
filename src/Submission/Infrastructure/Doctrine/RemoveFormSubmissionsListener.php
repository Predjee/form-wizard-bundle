<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;

/**
 * Removes a form's submissions together with the form, so their uploaded files go too and
 * the Form context needs no association to Submission. Payments and sent mails follow through
 * their own ON DELETE CASCADE.
 *
 * @internal
 */
#[AsDoctrineListener(event: Events::preRemove)]
final readonly class RemoveFormSubmissionsListener
{
    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private WizardFileStorageInterface $files,
    ) {
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        $form = $args->getObject();
        if (! $form instanceof WizardFormInterface) {
            return;
        }

        foreach ($this->submissions->iterateByFormUuid($form->getUuid()) as $submission) {
            $this->files->deleteSubmissionFiles($submission->getUuid());
            $this->submissions->remove($submission);
        }
    }
}
