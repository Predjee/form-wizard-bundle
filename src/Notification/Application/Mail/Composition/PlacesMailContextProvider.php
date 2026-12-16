<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Composition;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The places a registration takes beyond the limit, so the mail for the organisation can say it came in over it.
 *
 * @internal
 */
final readonly class PlacesMailContextProvider implements MailContextProviderInterface
{
    public function __construct(
        private SubmissionReservations $reservations,
    ) {
    }

    #[\Override]
    public function context(FormInterface $form, SubmissionInterface $submission, bool $statusMail): array
    {
        return [
            'overLimitPlaces' => $statusMail ? 0 : $this->reservations->placesOverLimit($submission),
        ];
    }

    #[\Override]
    public function variableNames(FormInterface $form): array
    {
        return [];
    }

    #[\Override]
    public function variables(FormInterface $form, SubmissionInterface $submission, ReceiptInterface $receipt): array
    {
        return [];
    }
}
