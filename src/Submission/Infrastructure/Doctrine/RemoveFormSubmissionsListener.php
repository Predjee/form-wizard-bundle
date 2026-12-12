<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * Removes a form's submissions together with the form, so the Form context needs no association to Submission;
 * {@see RemoveSubmissionFilesListener} deletes their uploaded files after the flush. Payments and sent mails follow through
 * their own ON DELETE CASCADE.
 *
 * @internal
 */
#[AsDoctrineListener(event: Events::preRemove)]
final readonly class RemoveFormSubmissionsListener
{
    public function __construct(
        private SubmissionRepositoryInterface $submissions,
    ) {
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        $form = $args->getObject();
        if (! $form instanceof FormInterface) {
            return;
        }

        foreach ($this->submissions->iterateByFormUuid($form->getUuid()) as $submission) {
            $this->submissions->remove($submission);
        }
    }
}
