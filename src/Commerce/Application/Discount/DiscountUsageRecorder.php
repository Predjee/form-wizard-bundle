<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Discount;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\AppliedDiscount;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Event\WizardSubmissionCompletedEvent;

/**
 * Counts a discount code once its submission is paid or completed without payment, never earlier.
 *
 * @internal
 */
final readonly class DiscountUsageRecorder
{
    public function __construct(
        private DiscountCodeRepositoryInterface $codes,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[AsEventListener]
    public function __invoke(WizardSubmissionCompletedEvent $event): void
    {
        foreach ($event->submission->getData() as $stepData) {
            $discount = \is_array($stepData) ? AppliedDiscount::fromArray($stepData[DiscountResolver::SNAPSHOT] ?? null) : null;
            if ($discount === null) {
                continue;
            }

            if (! $this->codes->recordUse($discount->code, $event->submission->getUuid())) {
                // Two customers paid for the last use at the same moment; both keep the discount they paid with.
                $this->logger->warning('Form wizard: discount code used more often than allowed.', [
                    'code' => $discount->code,
                    'submission' => $event->submission->getUuid(),
                ]);
            }

            return;
        }
    }
}
