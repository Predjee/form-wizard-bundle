<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * One delivery attempt of a webhook, for the admin overview. Only the most recent attempts are kept.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_webhook_attempts')]
#[ORM\Index(name: 'hive_webhook_attempts_form', columns: ['form_uuid', 'attempted_at'])]
final class WebhookAttempt
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'attempted_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $attemptedAt;

    public function __construct(
        #[ORM\Column(name: 'form_uuid', type: 'string', length: 36)]
        private string $formUuid,
        #[ORM\Column(name: 'webhook_id', type: 'string', length: 36)]
        private string $webhookId,
        #[ORM\Column(name: 'submission_uuid', type: 'string', length: 36)]
        private string $submissionUuid,
        #[ORM\Column(name: 'event', type: 'string', length: 40)]
        private string $event,
        #[ORM\Column(name: 'url', type: 'string', length: 2048)]
        private string $url,
        #[ORM\Column(name: 'status_code', type: 'integer', nullable: true)]
        private ?int $statusCode,
        #[ORM\Column(name: 'error', type: 'string', length: 500, nullable: true)]
        private ?string $error,
        #[ORM\Column(name: 'duration_ms', type: 'integer')]
        private int $durationMs,
    ) {
        $this->attemptedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAttemptedAt(): \DateTimeImmutable
    {
        return $this->attemptedAt;
    }

    public function getFormUuid(): string
    {
        return $this->formUuid;
    }

    public function getWebhookId(): string
    {
        return $this->webhookId;
    }

    public function getSubmissionUuid(): string
    {
        return $this->submissionUuid;
    }

    public function getEvent(): string
    {
        return $this->event;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    public function isSuccessful(): bool
    {
        return $this->error === null && $this->statusCode !== null && $this->statusCode >= 200 && $this->statusCode < 300;
    }
}
