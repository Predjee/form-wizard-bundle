<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Claims a notification of a type for a submission and records when it went out; the unique key keeps it to once.
 * A claim without `sentAt` is a send in progress, or one a crashed worker left behind.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_sent_notifications')]
#[ORM\UniqueConstraint(name: 'hive_sent_notification_unique', columns: ['submission_uuid', 'type'])]
final class SentMail
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'sent_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $sentAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Submission::class)]
        #[ORM\JoinColumn(name: 'submission_uuid', referencedColumnName: 'uuid', nullable: false, onDelete: 'CASCADE')]
        private Submission $submission,
        #[ORM\Column(name: 'type', type: 'string', length: 40)]
        private string $type,
        #[ORM\Column(name: 'claimed_at', type: 'datetime_immutable')]
        private \DateTimeImmutable $claimedAt = new \DateTimeImmutable(),
        bool $sent = true,
    ) {
        $this->sentAt = $sent ? $this->claimedAt : null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubmission(): SubmissionInterface
    {
        return $this->submission;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getClaimedAt(): \DateTimeImmutable
    {
        return $this->claimedAt;
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }
}
