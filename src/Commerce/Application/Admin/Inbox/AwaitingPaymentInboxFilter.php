<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox\InboxFilterInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;

/**
 * @internal
 */
#[AsTaggedItem(priority: 50)]
final readonly class AwaitingPaymentInboxFilter implements InboxFilterInterface
{
    #[\Override]
    public function key(): string
    {
        return 'awaiting_payment';
    }

    #[\Override]
    public function label(): string
    {
        return 'yiggle_form_wizard.submission.inbox.chip.awaiting_payment';
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        return new SubmissionListFilter([SubmissionStatus::AwaitingPayment]);
    }
}
