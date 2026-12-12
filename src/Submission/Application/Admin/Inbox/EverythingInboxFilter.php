<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;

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
        return 'yiggle_hive.submission.inbox.chip.all';
    }

    #[\Override]
    public function isOfferedFor(FormInterface $form): bool
    {
        return true;
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        return new SubmissionListFilter();
    }
}
