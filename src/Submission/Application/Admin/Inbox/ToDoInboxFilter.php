<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;

/**
 * @internal
 */
#[AsTaggedItem(priority: 90)]
final readonly class ToDoInboxFilter implements InboxFilterInterface
{
    /**
     * @param iterable<StillToDoInterface> $stillToDo
     */
    public function __construct(
        #[AutowireIterator(StillToDoInterface::TAG)]
        private iterable $stillToDo = [],
    ) {
    }

    #[\Override]
    public function key(): string
    {
        return 'to_do';
    }

    #[\Override]
    public function label(): string
    {
        return 'yiggle_hive.submission.inbox.chip.to_do';
    }

    #[\Override]
    public function isOfferedFor(FormInterface $form): bool
    {
        return $form->followsUpSubmissions();
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        $stillToDo = [];
        foreach ($this->stillToDo as $source) {
            array_push($stillToDo, ...$source->stillToDoOf($formUuid));
        }

        return new SubmissionListFilter(handled: false, stillToDo: array_values(array_unique($stillToDo)));
    }
}
