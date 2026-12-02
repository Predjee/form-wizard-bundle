<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Webhook;

use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;

final class InMemoryWebhookAttempts implements WebhookAttemptRepositoryInterface
{
    /**
     * @var list<WebhookAttempt> newest first
     */
    private array $attempts = [];

    #[\Override]
    public function record(WebhookAttempt $attempt): void
    {
        array_unshift($this->attempts, $attempt);
    }

    #[\Override]
    public function latestForForm(string $formUuid): array
    {
        return array_values(array_filter(
            $this->attempts,
            static fn (WebhookAttempt $attempt): bool => $attempt->getFormUuid() === $formUuid,
        ));
    }
}
