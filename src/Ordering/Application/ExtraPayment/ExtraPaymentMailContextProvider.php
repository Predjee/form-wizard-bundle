<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\ExtraPayment;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Ordering\Application\Admin\ExtraPayment\ExtraPaymentKind;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Money the order does not keep, so the mail for the organisation can say it came in.
 *
 * @internal
 */
final readonly class ExtraPaymentMailContextProvider implements MailContextProviderInterface
{
    public function __construct(
        private ExtraPaymentsInterface $extraPayments,
    ) {
    }

    #[\Override]
    public function context(FormInterface $form, SubmissionInterface $submission, bool $statusMail): array
    {
        $extra = ! $statusMail && $this->extraPayments->ofSubmissions([$submission->getUuid()]) !== [];

        return [
            'extraPayment' => $extra ? ExtraPaymentKind::of($submission)->value : null,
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
