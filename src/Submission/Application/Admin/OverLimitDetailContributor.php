<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Tells the editor that a registration takes places beyond the limit, because it was paid after its places were taken.
 *
 * @internal
 */
final readonly class OverLimitDetailContributor implements SubmissionDetailContributorInterface
{
    public function __construct(
        private SubmissionReservations $reservations,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function sections(SubmissionInterface $submission, string $locale): array
    {
        $places = $this->reservations->placesOverLimit($submission);
        if ($places === 0) {
            return [];
        }

        return [SubmissionDetailSection::notice(NoticeTone::Problem, $this->translator->trans(
            'yiggle_hive.submission.inbox.detail.over_limit',
            [
                '%count%' => $places,
            ],
            'admin',
            $locale,
        ))];
    }

    #[\Override]
    public function actionRoutes(): array
    {
        return [];
    }

    #[\Override]
    public function timeline(SubmissionInterface $submission): array
    {
        return [];
    }
}
