<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * What the payer sees on the checkout page and the bank statement: the form title and the reference, in the form's
 * language.
 *
 * @internal
 */
final readonly class PaymentDescription
{
    /**
     * Leaves room for the reference within the 255 characters payment providers such as Mollie accept.
     */
    private const int MAX_TITLE_LENGTH = 200;

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function for(SubmissionInterface $submission): string
    {
        $form = $submission->getForm();

        return $this->translator->trans('yiggle_hive.commerce.payment.description', [
            '%form%' => mb_substr($form->getTitle(), 0, self::MAX_TITLE_LENGTH),
            '%reference%' => $submission->getReference(),
        ], 'yiggle_hive', $form->getLocale());
    }
}
