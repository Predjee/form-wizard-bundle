<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Type;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Implement it to add mails for your own lifecycle states.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface LifecycleMailTypeProviderInterface
{
    public const string TAG = 'yiggle_hive.lifecycle_mail_type_provider';

    /**
     * @return iterable<LifecycleMailTypeInterface>
     */
    public function mailTypes(): iterable;

    /**
     * Asked again right before the mail is sent.
     */
    public function appliesToSubmission(LifecycleMailTypeInterface $type, SubmissionInterface $submission): bool;
}
