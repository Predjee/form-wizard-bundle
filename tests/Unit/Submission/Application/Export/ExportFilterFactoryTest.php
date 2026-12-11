<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Export;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Application\Export\ExportFilterFactory;
use Yiggle\Hive\Submission\Application\Export\SpreadsheetExportWriterInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;

final class ExportFilterFactoryTest extends TestCase
{
    public function testThePeriodIncludesItsLastDay(): void
    {
        $filter = $this->factory()->fromQuery(new Form('form'), [
            'from' => '2027-01-01',
            'to' => '2027-01-31',
        ]);

        self::assertEquals(new \DateTimeImmutable('2027-01-01 00:00'), $filter->from);
        self::assertEquals(new \DateTimeImmutable('2027-02-01 00:00'), $filter->until);
    }

    public function testStatusesAndAmountsAreRead(): void
    {
        $filter = $this->factory()->fromQuery(new Form('form'), [
            'statuses' => ['completed', '', 'awaiting_payment'],
            'minTotal' => '12,50',
            'maxTotal' => 40,
        ]);

        self::assertSame([SubmissionStatus::Completed, SubmissionStatus::AwaitingPayment], $filter->statuses);
        self::assertSame(1250, $filter->minTotalMinor);
        self::assertSame(4000, $filter->maxTotalMinor);
        self::assertSame([], $filter->fields);
    }

    public function testAFreeFormExportsEveryoneButTheCancelledByDefault(): void
    {
        self::assertNotContains(SubmissionStatus::Cancelled->value, $this->factory()->options(new Form('form'), 'en')['defaultStatuses']);
        self::assertContains(SubmissionStatus::Completed->value, $this->factory()->options(new Form('form'), 'en')['defaultStatuses']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'a date in another format' => [[
            'from' => '01-02-2027',
        ], 'Invalid date.'];
        yield 'a day the month does not have' => [[
            'to' => '2027-02-30',
        ], 'Invalid date.'];
        yield 'an end before the start' => [[
            'from' => '2027-02-01',
            'to' => '2027-01-31',
        ], 'The period ends before it starts.'];
        yield 'an unknown status' => [[
            'statuses' => ['shipped'],
        ], 'Unknown submission status.'];
        yield 'an amount that is none' => [[
            'minTotal' => 'ten',
        ], 'Invalid amount.'];
        yield 'answer filters that are no list' => [[
            'filters' => '{"key": "x"}',
        ], 'Invalid answer filters.'];
        yield 'a field the form does not have' => [[
            'filters' => '[{"key": "step::email", "operator": "contains", "value": "x"}]',
        ], 'Unknown field or operator in the answer filters.'];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('refused')]
    public function testRefusesWhatIsNotValidForTheForm(array $query, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->factory()->fromQuery(new Form('form'), $query);
    }

    private function factory(): ExportFilterFactory
    {
        return new ExportFilterFactory(
            new ConditionFieldTypes(new FieldTypeRegistry(new ServiceLocator([]))),
            new IdentityTranslator(),
            PaymentProfiles::of(new InMemoryFormPaymentSettings()),
            $this->createStub(SpreadsheetExportWriterInterface::class),
        );
    }
}
