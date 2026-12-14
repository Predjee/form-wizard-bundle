<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Application\FormCharges;
use Yiggle\Hive\Submission\Application\Admin\Inbox\InboxFilterInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;

/**
 * @internal
 */
#[AsTaggedItem(priority: 40)]
final readonly class RefundedInboxFilter implements InboxFilterInterface
{
    public function __construct(
        private RefundedSubmissionsInterface $refunds,
        private FormCharges $charges,
    ) {
    }

    #[\Override]
    public function key(): string
    {
        return 'refunded';
    }

    #[\Override]
    public function label(): string
    {
        return 'yiggle_hive.submission.inbox.chip.refunded';
    }

    #[\Override]
    public function isOfferedFor(FormInterface $form): bool
    {
        return $this->charges->costsMoney($form);
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        return new SubmissionListFilter(uuids: $this->refunds->refundedSubmissionsOf($formUuid));
    }
}
