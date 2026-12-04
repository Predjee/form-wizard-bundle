<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;

/**
 * @internal
 */
#[AsTaggedItem(priority: 90)]
final readonly class ToDoInboxFilter implements InboxFilterInterface
{
    #[\Override]
    public function key(): string
    {
        return 'to_do';
    }

    #[\Override]
    public function label(): string
    {
        return 'yiggle_form_wizard.submission.inbox.chip.to_do';
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        return new SubmissionListFilter(handled: false);
    }
}
