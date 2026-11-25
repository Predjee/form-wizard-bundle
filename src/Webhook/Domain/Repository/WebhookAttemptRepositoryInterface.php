<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Domain\Repository;

use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;

/**
 * @internal
 */
interface WebhookAttemptRepositoryInterface
{
    /**
     * Stores the attempt and keeps only the most recent attempts of its webhook.
     */
    public function record(WebhookAttempt $attempt): void;

    /**
     * @return list<WebhookAttempt> newest first
     */
    public function latestForForm(string $formUuid): array;
}
