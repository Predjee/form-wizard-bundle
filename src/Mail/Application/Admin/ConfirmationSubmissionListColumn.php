<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Admin;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Mail\Application\MessageHandler\SendConfirmationMailsHandler;
use Yiggle\FormWizardBundle\Mail\Application\Port\CustomerMailerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailQueryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListColumnInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal The customer's address and whether the confirmation went out, in the submissions list.
 */
final readonly class ConfirmationSubmissionListColumn implements SubmissionListColumnInterface
{
    private const string DOMAIN = 'admin';

    public function __construct(
        private CustomerMailerInterface $customerMailer,
        private SentMailQueryInterface $sentMails,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function columns(array $submissions, string $locale): array
    {
        $sentAt = $this->sentMails->sentAt(
            array_map(static fn (WizardSubmissionInterface $submission): string => $submission->getUuid(), $submissions),
            SendConfirmationMailsHandler::TYPE,
        );

        $columns = [];
        foreach ($submissions as $submission) {
            $columns[$submission->getUuid()] = [
                'email' => $this->customerMailer->customerAddress($submission),
                'confirmation' => $this->confirmation($submission, $sentAt[$submission->getUuid()] ?? null, $locale),
            ];
        }

        return $columns;
    }

    private function confirmation(WizardSubmissionInterface $submission, ?\DateTimeImmutable $confirmedAt, string $locale): string
    {
        if ($confirmedAt !== null) {
            return $this->translator->trans('yiggle_form_wizard.submission.confirmation.sent', [
                '%date%' => $confirmedAt->format('d-m-Y H:i'),
            ], self::DOMAIN, $locale);
        }

        return $this->translator->trans($submission->getStatus() === SubmissionStatus::Completed
            ? 'yiggle_form_wizard.submission.confirmation.unsent'
            : 'yiggle_form_wizard.submission.confirmation.not_applicable', [], self::DOMAIN, $locale);
    }
}
