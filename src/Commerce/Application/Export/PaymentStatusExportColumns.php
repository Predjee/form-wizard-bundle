<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Export;

use Symfony\Contracts\Translation\TranslatorInterface;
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
        private LatestPaymentStatusesInterface $payments,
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
    public function cells(WizardFormInterface $form, array $submissions): array
    {
        if (! $this->commerce->collectsPayment($form) || $submissions === []) {
            return [];
        }
        $uuids = array_map(static fn (WizardSubmissionInterface $submission): string => $submission->getUuid(), $submissions);
        $statuses = $this->payments->latestStatusesOf($uuids);
        $header = $this->header();

        $cells = [];
        foreach ($uuids as $uuid) {
            $status = $statuses[$uuid] ?? null;
            $cells[$uuid] = [
                $header => $status === null ? '' : $this->trans('commerce.payment_status.' . $status->value),
            ];
        }

        return $cells;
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
