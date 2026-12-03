<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\MessageHandler;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Mail\Application\Confirmation\ConfirmationDelivery;
use Yiggle\FormWizardBundle\Submission\Application\Message\ProcessSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Sends the organisation mail and the customer confirmation of a finished submission once each, logged under
 * {@see self::ADMIN_TYPE} and {@see self::TYPE}.
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class SendConfirmationMailsHandler
{
    public const string TYPE = ConfirmationDelivery::CUSTOMER_TYPE;

    public const string ADMIN_TYPE = ConfirmationDelivery::ADMIN_TYPE;

    public function __construct(
        private WizardSubmissionRepositoryInterface $submissions,
        private ConfirmationDelivery $delivery,
    ) {
    }

    public function __invoke(ProcessSubmission $message): void
    {
        $submission = $this->submissions->findByUuid($message->submissionUuid);
        if ($submission !== null) {
            $this->delivery->deliver($submission);
        }
    }
}
