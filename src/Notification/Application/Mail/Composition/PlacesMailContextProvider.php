<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Composition;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * So the organisation's mail can say it came in over the limit.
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
