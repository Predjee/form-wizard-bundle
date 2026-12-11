<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Admin\Inbox;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Application\Admin\Inbox\EverythingInboxFilter;
use Yiggle\Hive\Submission\Application\Admin\Inbox\InboxFilters;
use Yiggle\Hive\Submission\Application\Admin\Inbox\ToDoInboxFilter;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;

final class InboxFiltersTest extends TestCase
{
    public function testAChipKeyTurnsIntoItsFilter(): void
    {
        $filters = $this->filters($this->createStub(SubmissionAdminQueryInterface::class));

        self::assertFalse($filters->filterFor('to_do', self::followedUp())->handled);
        self::assertEquals(new SubmissionListFilter(), $filters->filterFor('all', self::followedUp()));
    }

    public function testAnUnknownKeyFiltersNothing(): void
    {
        $filters = $this->filters($this->createStub(SubmissionAdminQueryInterface::class));

        self::assertEquals(new SubmissionListFilter(), $filters->filterFor('gone', self::followedUp()));
    }

    public function testAFormWithoutFollowUpHasNoToDoChip(): void
    {
        $queries = $this->createStub(SubmissionAdminQueryInterface::class);
        $queries->method('countsForForm')->willReturnCallback(static fn (string $form, ?string $search, array $filters): array => array_map(static fn (): int => 5, $filters));
        $filters = $this->filters($queries);

        self::assertEquals(new SubmissionListFilter(), $filters->filterFor('to_do', new Form('form')));
        self::assertSame(['all'], array_column($filters->counts(new Form('form'), null, 'en'), 'key'));
    }

    public function testCountsKeepTheChipOrderAndPassTheSearchInOneQuery(): void
    {
        $queries = $this->createMock(SubmissionAdminQueryInterface::class);
        $queries->expects(self::once())
            ->method('countsForForm')
            ->willReturnCallback(static function (string $form, ?string $search, array $filters): array {
                self::assertSame('form', $form);
                self::assertSame('an', $search);

                return array_map(static fn (SubmissionListFilter $filter): int => $filter->handled === false ? 2 : 5, $filters);
            });

        self::assertSame([
            [
                'key' => 'all',
                'label' => 'yiggle_hive.submission.inbox.chip.all',
                'count' => 5,
            ],
            [
                'key' => 'to_do',
                'label' => 'yiggle_hive.submission.inbox.chip.to_do',
                'count' => 2,
            ],
        ], $this->filters($queries)->counts(self::followedUp(), 'an', 'en'));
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

    private static function followedUp(): Form
    {
        return new Form('form')->followUpSubmissions(true);
    }
}
