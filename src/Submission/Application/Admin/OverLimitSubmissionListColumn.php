<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\ReservationRepositoryInterface;

/**
 * The places a registration takes beyond the limit, so the inbox can mark one that was paid after its places were
 * taken.
 *
 * @internal
 */
final readonly class OverLimitSubmissionListColumn implements SubmissionListColumnInterface
{
    public const string FIELD = 'overLimit';

    public function __construct(
        private ReservationRepositoryInterface $reservations,
    ) {
    }

    #[\Override]
    public function columns(array $submissions, string $locale): array
    {
        $overLimit = $this->reservations->overLimitBySubmission(array_map(
            static fn (SubmissionInterface $submission): string => $submission->getUuid(),
            $submissions,
        ));

        return array_map(static fn (int $places): array => [
            self::FIELD => $places,
        ], $overLimit);
    }
}
