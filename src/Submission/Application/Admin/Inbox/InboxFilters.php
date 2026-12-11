<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;

/**
 * The filter chips of the inbox and how many people each one holds.
 *
 * @internal
 */
final readonly class InboxFilters
{
    private const string DOMAIN = 'admin';

    /**
     * @param iterable<InboxFilterInterface> $filters highest priority first
     */
    public function __construct(
        private SubmissionAdminQueryInterface $submissions,
        private TranslatorInterface $translator,
        #[AutowireIterator(InboxFilterInterface::TAG)]
        private iterable $filters = [],
    ) {
    }

    /**
     * An unknown key or a chip the form does not offer shows everything, so an outdated link still opens the inbox.
     */
    public function filterFor(string $key, FormInterface $form): SubmissionListFilter
    {
        foreach ($this->offeredFor($form) as $filter) {
            if ($filter->key() === $key) {
                return $filter->filter($form->getUuid());
            }
        }

        return new SubmissionListFilter();
    }

    /**
     * Counts follow the search, so a chip says how many matches it would show.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    public function counts(FormInterface $form, ?string $search, string $locale): array
    {
        $filters = [];
        foreach ($this->offeredFor($form) as $filter) {
            $filters[$filter->key()] = $filter;
        }
        $counts = $this->submissions->countsForForm($form->getUuid(), $search, array_map(
            static fn (InboxFilterInterface $filter): SubmissionListFilter => $filter->filter($form->getUuid()),
            $filters,
        ));

        return array_values(array_map(fn (InboxFilterInterface $filter): array => [
            'key' => $filter->key(),
            'label' => $this->translator->trans($filter->label(), [], self::DOMAIN, $locale),
            'count' => $counts[$filter->key()],
        ], $filters));
    }

    /**
     * @return iterable<InboxFilterInterface>
     */
    private function offeredFor(FormInterface $form): iterable
    {
        foreach ($this->filters as $filter) {
            if ($filter->isOfferedFor($form)) {
                yield $filter;
            }
        }
    }
}
