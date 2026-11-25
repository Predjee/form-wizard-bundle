<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Scheduler;

use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Yiggle\FormWizardBundle\Submission\Application\Message\PurgeExpiredSubmissions;

/**
 * Registered only with symfony/scheduler installed; runs once `messenger:consume scheduler_yiggle_form_wizard` does.
 *
 * @internal
 */
#[AsSchedule('yiggle_form_wizard')]
final readonly class RetentionScheduleProvider implements ScheduleProviderInterface
{
    #[\Override]
    public function getSchedule(): Schedule
    {
        return new Schedule()->add(RecurringMessage::cron('17 3 * * *', new PurgeExpiredSubmissions()));
    }
}
