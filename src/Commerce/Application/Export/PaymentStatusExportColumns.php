<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Export;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionExportColumnsInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Status of the latest payment, for forms that collect a payment.
 *
 * @internal
 */
final readonly class PaymentStatusExportColumns implements SubmissionExportColumnsInterface
{
    private const string DOMAIN = 'yiggle_form_wizard';

    public function __construct(
        private SubmissionPaymentRepositoryInterface $payments,
        private CommerceFeature $commerce,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function headers(WizardFormInterface $form): array
    {
        return $this->commerce->collectsPayment($form) ? [$this->header()] : [];
    }

    #[\Override]
    public function cells(WizardFormInterface $form, WizardSubmissionInterface $submission): array
    {
        if (! $this->commerce->collectsPayment($form)) {
            return [];
        }
        $payment = $this->payments->latestOf($submission);

        return [
            $this->header() => $payment === null ? '' : $this->trans('commerce.payment_status.' . $payment->getStatus()->value),
        ];
    }

    private function header(): string
    {
        return $this->trans('commerce.csv.payment_status');
    }

    private function trans(string $id): string
    {
        return $this->translator->trans(self::DOMAIN . '.' . $id, [], self::DOMAIN);
    }
}
