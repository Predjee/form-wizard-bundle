<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Records that a notification of a type went out for a submission; the unique key keeps it to once.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_sent_notifications')]
#[ORM\UniqueConstraint(name: 'fw_sent_notification_unique', columns: ['submission_uuid', 'type'])]
class SentMail
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'sent_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $sentAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: WizardSubmissionInterface::class)]
        #[ORM\JoinColumn(name: 'submission_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private WizardSubmissionInterface $submission,
        #[ORM\Column(name: 'type', type: 'string', length: 40)]
        private string $type,
    ) {
        $this->sentAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubmission(): WizardSubmissionInterface
    {
        return $this->submission;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getSentAt(): \DateTimeImmutable
    {
        return $this->sentAt;
    }
}
