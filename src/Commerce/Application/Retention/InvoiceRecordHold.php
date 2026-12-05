<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Retention;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Retention\SubmissionRecordHoldInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Invoices must be kept for the fiscal period, so their submission stays as a record until the last one expires.
 *
 * @internal
 */
final readonly class InvoiceRecordHold implements SubmissionRecordHoldInterface
{
    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private ClockInterface $clock,
        #[Autowire(param: 'yiggle_form_wizard.commerce.invoices.keep_years')]
        private int $keepYears = 7,
    ) {
    }

    #[\Override]
    public function holds(WizardSubmissionInterface $submission): bool
    {
        $keepFrom = $this->clock->now()->modify(\sprintf('-%d years', $this->keepYears));
        foreach ($this->invoices->forSubmissions([$submission->getUuid()])[$submission->getUuid()] ?? [] as $invoice) {
            if ($invoice->getIssuedAt() > $keepFrom) {
                return true;
            }
        }

        return false;
    }
}
