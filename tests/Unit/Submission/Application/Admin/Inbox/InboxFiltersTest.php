<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Admin\Inbox;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox\EverythingInboxFilter;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox\InboxFilters;
use Yiggle\FormWizardBundle\Submission\Application\Admin\Inbox\ToDoInboxFilter;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionListFilter;

final class InboxFiltersTest extends TestCase
{
    public function testAChipKeyTurnsIntoItsFilter(): void
    {
        $filters = $this->filters($this->createStub(SubmissionAdminQueryInterface::class));

        self::assertFalse($filters->filterFor('to_do', 'form')->handled);
        self::assertEquals(new SubmissionListFilter(), $filters->filterFor('all', 'form'));
    }

    public function testAnUnknownKeyFiltersNothing(): void
    {
        $filters = $this->filters($this->createStub(SubmissionAdminQueryInterface::class));

        self::assertEquals(new SubmissionListFilter(), $filters->filterFor('gone', 'form'));
    }

    public function testCountsKeepTheChipOrderAndPassTheSearch(): void
    {
        $queries = $this->createMock(SubmissionAdminQueryInterface::class);
        $queries->expects(self::exactly(2))
            ->method('countForForm')
            ->willReturnCallback(static function (string $form, ?string $search, SubmissionListFilter $filter): int {
                self::assertSame('form', $form);
                self::assertSame('an', $search);

                return $filter->handled === false ? 2 : 5;
            });

        self::assertSame([
            [
                'key' => 'all',
                'label' => 'yiggle_form_wizard.submission.inbox.chip.all',
                'count' => 5,
            ],
            [
                'key' => 'to_do',
                'label' => 'yiggle_form_wizard.submission.inbox.chip.to_do',
                'count' => 2,
            ],
        ], $this->filters($queries)->counts('form', 'an', 'en'));
    }

    public function testAnEmptyUuidRestrictionMatchesNothing(): void
    {
        self::assertTrue(new SubmissionListFilter(uuids: [])->matchesNothing());
        self::assertFalse(new SubmissionListFilter(uuids: ['a'])->matchesNothing());
        self::assertFalse(new SubmissionListFilter()->matchesNothing());
    }

    private function filters(SubmissionAdminQueryInterface $queries): InboxFilters
    {
        return new InboxFilters($queries, new IdentityTranslator(), [new EverythingInboxFilter(), new ToDoInboxFilter()]);
    }
}
