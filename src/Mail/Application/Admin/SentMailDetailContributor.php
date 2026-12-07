<?php

declare(strict_types=1);

namespace Yiggle\Hive\Mail\Application\Admin;

use Yiggle\Hive\Mail\Application\MessageHandler\SendStatusMailHandler;
use Yiggle\Hive\Mail\Application\Port\SentMailQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal Puts every sent notification on the timeline of the submission detail.
 */
final readonly class SentMailDetailContributor implements SubmissionDetailContributorInterface
{
    public function __construct(
        private SentMailQueryInterface $sentMails,
    ) {
    }

    #[\Override]
    public function sections(WizardSubmissionInterface $submission, string $locale): array
    {
        return [];
    }

    #[\Override]
    public function actionRoutes(): array
    {
        return [];
    }

    #[\Override]
    public function timeline(WizardSubmissionInterface $submission): array
    {
        $events = [];
        foreach ($this->sentMails->sentFor($submission->getUuid()) as $type => $sentAt) {
            $events[] = ['mail.' . explode(SendStatusMailHandler::OCCURRENCE_SEPARATOR, $type, 2)[0], $sentAt];
        }

        return $events;
    }
}
