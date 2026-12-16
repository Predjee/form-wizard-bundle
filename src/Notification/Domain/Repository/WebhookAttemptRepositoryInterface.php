<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Domain\Repository;

use Yiggle\Hive\Notification\Domain\Model\WebhookAttempt;

/**
 * @internal
 */
interface WebhookAttemptRepositoryInterface
{
    public function record(WebhookAttempt $attempt): void;

    /**
     * @return list<WebhookAttempt> newest first
     */
    public function latestForForm(string $formUuid): array;
}
