<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Webhook\Payload;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Adds data to the webhook payload: keys of the `submission` object, after `status`, and sections after `answers`.
 * Autoconfigured; return the same keys for every submission of a form, `null` where there is no value, so a receiver
 * sees a stable document.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface WebhookPayloadContributorInterface
{
    public const string TAG = 'yiggle_hive.webhook_payload_contributor';

    /**
     * @return array<string, scalar|null>
     */
    public function submissionFields(SubmissionInterface $submission): array;

    /**
     * @return array<string, mixed> top-level sections, JSON-serializable
     */
    public function sections(SubmissionInterface $submission): array;
}
