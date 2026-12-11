<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;
use Yiggle\Hive\Submission\Domain\Model\FollowUpIsOff;

/**
 * The views of the inbox, narrowed by the editor's filters, and how many people each view holds.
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
        private InboxAnswerFilters $answers,
        #[AutowireIterator(InboxFilterInterface::TAG)]
        private iterable $filters = [],
    ) {
    }

    /**
     * An unknown key or a view the form does not offer shows everything, so an outdated link still opens the inbox.
     */
    public function filterFor(string $key, FormInterface $form, SubmissionListFilter $narrowing = new SubmissionListFilter()): SubmissionListFilter
    {
        foreach ($this->offeredFor($form) as $filter) {
            if ($filter->key() === $key) {
                return $filter->filter($form->getUuid())->and($narrowing);
            }
        }

        return $narrowing;
    }

    /**
     * The editor's filters: `filter[status]=a,b`, `filter[createdAt][from|to]=Y-m-d`, `filter[handled]=true|false`
     * and `filter[answers][<question>][]=<value>`.
     *
     * @param array<string, mixed> $query
     *
     * @throws FollowUpIsOff when the handled filter is used on a form that does not follow up its submissions
     * @throws \InvalidArgumentException when an answer filter names a question or option the form does not have
     */
    public function narrowing(FormInterface $form, array $query): SubmissionListFilter
    {
        $answers = $this->answers->answersFrom($form, \is_array($query['answers'] ?? null) ? $query['answers'] : []);

        return SubmissionListFilter::fromQuery($query, $form)->and(new SubmissionListFilter(answers: $answers));
    }

    /**
     * Counts follow the search and the editor's filters, so a view says how many people it would show.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    public function counts(FormInterface $form, ?string $search, string $locale, SubmissionListFilter $narrowing = new SubmissionListFilter()): array
    {
        $filters = [];
        foreach ($this->offeredFor($form) as $filter) {
            $filters[$filter->key()] = $filter;
        }
        $counts = $this->submissions->countsForForm($form->getUuid(), $search, array_map(
            static fn (InboxFilterInterface $filter): SubmissionListFilter => $filter->filter($form->getUuid())->and($narrowing),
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
