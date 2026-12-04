<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;

/**
 * @internal
 */
#[AsTaggedItem(priority: 100)]
final readonly class EverythingInboxFilter implements InboxFilterInterface
{
    public const string KEY = 'all';

    #[\Override]
    public function key(): string
    {
        return self::KEY;
    }

    #[\Override]
    public function label(): string
    {
        return 'yiggle_form_wizard.submission.inbox.chip.all';
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        return new SubmissionListFilter();
    }
}
