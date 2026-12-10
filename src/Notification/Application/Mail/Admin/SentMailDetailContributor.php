<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Admin;

use Yiggle\Hive\Notification\Application\Mail\Confirmation\ConfirmationDelivery;
use Yiggle\Hive\Notification\Application\Mail\MessageHandler\SendStatusMailHandler;
use Yiggle\Hive\Notification\Application\Mail\Port\CustomerMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\SentMailQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal Puts every sent notification on the timeline of the submission detail.
 */
final readonly class SentMailDetailContributor implements SubmissionDetailContributorInterface
{
    public function __construct(
        private SentMailQueryInterface $sentMails,
        private CustomerMailerInterface $customers,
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
            if ($this->wentOut($submission, $type)) {
                $events[] = ['mail.' . explode(SendStatusMailHandler::OCCURRENCE_SEPARATOR, $type, 2)[0], $sentAt];
            }
        }

        return $events;
    }

    /**
     * The confirmation and the organisation's mail are logged once handled, also when the form had nobody to send them
     * to, so the queue does not try again; only one that could have gone out is shown as sent.
     */
    private function wentOut(WizardSubmissionInterface $submission, string $type): bool
    {
        $settings = $submission->getForm()->getMailSettings();

        return match ($type) {
            ConfirmationDelivery::CUSTOMER_TYPE => ! $settings->isDisableCustomerMails() && $this->customers->customerAddress($submission) !== null,
            ConfirmationDelivery::ADMIN_TYPE => ! $settings->isDisableAdminMails() && $settings->getReceivers() !== [],
            default => true,
        };
    }
}
