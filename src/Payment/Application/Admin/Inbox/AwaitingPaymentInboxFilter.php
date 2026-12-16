<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Application\FormCharges;
use Yiggle\Hive\Submission\Application\Admin\Inbox\InboxFilterInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * @internal
 */
#[AsTaggedItem(priority: 50)]
final readonly class AwaitingPaymentInboxFilter implements InboxFilterInterface
{
    public function __construct(
        private FormCharges $charges,
    ) {
    }

    #[\Override]
    public function key(): string
    {
        return 'awaiting_payment';
    }

    #[\Override]
    public function label(): string
    {
        return 'yiggle_hive.submission.inbox.chip.awaiting_payment';
    }

    #[\Override]
    public function isOfferedFor(FormInterface $form): bool
    {
        return $this->charges->collectsOnline($form);
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        return new SubmissionListFilter([SubmissionStatus::AwaitingPayment]);
    }
}
