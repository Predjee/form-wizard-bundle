<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Admin;

use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;

/**
 * Groups a form's delivery attempts per webhook for its card on the settings tab: the last delivery and the earlier ones,
 * newest first. Contains no answers or personal data.
 *
 * @internal
 */
final class WebhookDeliverySummary
{
    private function __construct()
    {
    }

    /**
     * @param iterable<WebhookAttempt> $attempts in any order
     * @return array<string, array{last: array<string, mixed>, attempts: list<array<string, mixed>>}>
     */
    public static function of(iterable $attempts): array
    {
        $byWebhook = [];
        foreach ($attempts as $attempt) {
            $byWebhook[$attempt->getWebhookId()][] = $attempt;
        }

        $summary = [];
        foreach ($byWebhook as $webhookId => $list) {
            usort($list, static fn (WebhookAttempt $a, WebhookAttempt $b): int => [$b->getAttemptedAt(), $b->getId()] <=> [$a->getAttemptedAt(), $a->getId()]);
            $rows = array_map(self::row(...), $list);
            $summary[(string) $webhookId] = [
                'last' => $rows[0],
                'attempts' => $rows,
            ];
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(WebhookAttempt $attempt): array
    {
        return [
            'attemptedAt' => $attempt->getAttemptedAt()->format(\DATE_ATOM),
            'event' => $attempt->getEvent(),
            'succeeded' => $attempt->isSuccessful(),
            'statusCode' => $attempt->getStatusCode(),
            'error' => $attempt->getError(),
            'durationMs' => $attempt->getDurationMs(),
            'reference' => $attempt->getSubmissionUuid(),
        ];
    }
}
