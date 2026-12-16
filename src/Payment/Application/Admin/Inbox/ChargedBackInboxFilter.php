<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Application\FormCharges;
use Yiggle\Hive\Submission\Application\Admin\Inbox\InboxFilterInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;

/**
 * @internal
 */
#[AsTaggedItem(priority: 35)]
final readonly class ChargedBackInboxFilter implements InboxFilterInterface
{
    public function __construct(
        private ChargedBackSubmissionsInterface $chargebacks,
        private FormCharges $charges,
    ) {
    }

    #[\Override]
    public function key(): string
    {
        return 'charged_back';
    }

    #[\Override]
    public function label(): string
    {
        return 'yiggle_hive.submission.inbox.chip.charged_back';
    }

    #[\Override]
    public function isOfferedFor(FormInterface $form): bool
    {
        return $this->charges->collectsOnline($form);
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        return new SubmissionListFilter(uuids: $this->chargebacks->chargedBackSubmissionsOf($formUuid));
    }
}
