<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;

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
     * An unknown key shows everything, so an outdated link still opens the inbox.
     */
    public function filterFor(string $key, string $formUuid): SubmissionListFilter
    {
        foreach ($this->filters as $filter) {
            if ($filter->key() === $key) {
                return $filter->filter($formUuid);
            }
        }

        return new SubmissionListFilter();
    }

    /**
     * Counts follow the search, so a chip says how many matches it would show.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    public function counts(string $formUuid, ?string $search, string $locale): array
    {
        $counts = [];
        foreach ($this->filters as $filter) {
            $counts[] = [
                'key' => $filter->key(),
                'label' => $this->translator->trans($filter->label(), [], self::DOMAIN, $locale),
                'count' => $this->submissions->countForForm($formUuid, $search, $filter->filter($formUuid)),
            ];
        }

        return $counts;
    }
}
