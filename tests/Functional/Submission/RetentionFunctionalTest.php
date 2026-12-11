<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Message\PurgeExpiredSubmissions;
use Yiggle\Hive\Submission\Application\Retention\SubmissionRecordHoldInterface;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\SubmissionPurger;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\SubmissionRepository;
use Yiggle\Hive\Submission\Infrastructure\Scheduler\PurgeExpiredSubmissionsHandler;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Upload\Application\Storage\FileStorageInterface;

/**
 * Retention per form, scheduled purge, anonymising paid submissions and personal-data requests.
 */
final class RetentionFunctionalTest extends FunctionalTestCase
{
    public function testEveryFormUsesItsOwnRetentionPeriod(): void
    {
        $short = $this->persistForm('short', 3);
        $forever = $this->persistForm('forever', 0);
        $default = $this->persistForm('default', null);
        $this->persistSubmission($short, 'short-old', '-4 months');
        $this->persistSubmission($short, 'short-new', '-2 months');
        $this->persistSubmission($forever, 'forever-old', '-5 years');
        $this->persistSubmission($default, 'default-old', '-7 months');
        $this->persistSubmission($default, 'default-new', '-5 months');

        $result = $this->purger(6)->purgeExpired(false);

        self::assertSame([
            'deleted' => 2,
            'anonymized' => 0,
        ], $result);
        self::assertSame(['default-new', 'forever-old', 'short-new'], $this->remainingUuids());
    }

    public function testWithoutABundleDefaultFormsOnDefaultAreKept(): void
    {
        $this->persistSubmission($this->persistForm('default', null), 'old', '-10 years');

        self::assertSame([
            'deleted' => 0,
            'anonymized' => 0,
        ], $this->purger(null)->purgeExpired(false));
        self::assertSame(['old'], $this->remainingUuids());
    }

    public function testAHeldSubmissionIsAnonymisedInsteadOfDeleted(): void
    {
        $form = $this->persistForm('form', 3);
        $held = $this->persistSubmission($form, 'held', '-4 months', SubmissionStatus::Completed);
        $held->writeNote('Called back');
        $this->persistSubmission($form, 'free', '-4 months', SubmissionStatus::Completed);
        $this->em->flush();
        $this->writeUpload('held');
        $hold = new class() implements SubmissionRecordHoldInterface {
            public function holds(SubmissionInterface $submission): bool
            {
                return $submission->getUuid() === 'held';
            }
        };

        self::assertSame([
            'deleted' => 1,
            'anonymized' => 1,
        ], $this->purger(null, [$hold])->purgeExpired(false));

        $this->em->clear();
        self::assertSame(['held'], $this->remainingUuids());
        $kept = $this->em->find(Submission::class, 'held');
        self::assertNotNull($kept);
        self::assertSame([], $kept->getData());
        self::assertNull($kept->getInternalNote());
        self::assertFalse($this->filesystem()->fileExists('submissions/held/file'));
    }

    public function testPaidSubmissionsAreAnonymisedAndUploadsDeleted(): void
    {
        $form = $this->persistForm('form', 3);
        $paid = $this->persistSubmission($form, 'paid', '-4 months', SubmissionStatus::Completed, totalMinor: 1250, returnUrl: 'https://example.com/return');
        $paid->writeNote('Called back');
        $this->persistSubmission($form, 'open', '-4 months', SubmissionStatus::AwaitingPayment);
        $this->em->flush();
        $this->writeUpload('paid');
        $this->writeUpload('open');

        $tester = $this->tester('yiggle:hive:purge');
        self::assertSame(Command::SUCCESS, $tester->execute([
            '--anonymize-paid' => true,
        ]));
        self::assertStringContainsString('Deleted 1 submission(s) and anonymised 1 paid submission(s)', $tester->getDisplay());

        $this->em->clear();
        self::assertSame(['paid'], $this->remainingUuids());
        $kept = $this->em->find(Submission::class, 'paid');
        self::assertInstanceOf(Submission::class, $kept);
        self::assertSame([], $kept->getData());
        self::assertNull($kept->getReturnUrl());
        self::assertNull($kept->getInternalNote());
        self::assertSame(1250, $kept->getTotalAmountMinor());
        self::assertSame(SubmissionStatus::Completed, $kept->getStatus());
        self::assertFalse($this->filesystem()->fileExists('submissions/paid/file'));
        self::assertFalse($this->filesystem()->fileExists('submissions/open/file'));

        // A second run leaves the already anonymised submission alone.
        $tester->execute([
            '--anonymize-paid' => true,
        ]);
        self::assertStringContainsString('Deleted 0 submission(s) and anonymised 0 paid submission(s)', $tester->getDisplay());
    }

    public function testPaidSubmissionsAreDeletedWithoutAnonymising(): void
    {
        $this->persistSubmission($this->persistForm('form', 3), 'paid', '-4 months', SubmissionStatus::Completed);

        self::assertSame(Command::SUCCESS, $this->tester('yiggle:hive:purge')->execute([]));

        self::assertSame([], $this->remainingUuids());
    }

    public function testOlderThanLimitedToOneForm(): void
    {
        $this->persistSubmission($this->persistForm('a', 0), 'a-old', '-2 months');
        $this->persistSubmission($this->persistForm('b', 0), 'b-old', '-2 months');

        $tester = $this->tester('yiggle:hive:purge');
        self::assertSame(Command::SUCCESS, $tester->execute([
            '--older-than' => '1',
            '--form' => 'a',
        ]));
        self::assertStringContainsString('older than 1 months', $tester->getDisplay());

        $this->em->clear();
        self::assertSame(['b-old'], $this->remainingUuids());
    }

    public function testDryRunChangesNothing(): void
    {
        $form = $this->persistForm('form', 3);
        $this->persistSubmission($form, 'old', '-4 months');
        $this->persistSubmission($form, 'paid', '-4 months', SubmissionStatus::Completed);
        $this->writeUpload('old');

        $tester = $this->tester('yiggle:hive:purge');
        self::assertSame(Command::SUCCESS, $tester->execute([
            '--anonymize-paid' => true,
            '--dry-run' => true,
        ]));
        self::assertStringContainsString('Would delete 1 submission(s) and anonymised 1 paid submission(s)', $tester->getDisplay());

        $this->em->clear();
        self::assertSame(['old', 'paid'], $this->remainingUuids());
        self::assertNotSame([], $this->em->find(Submission::class, 'paid')?->getData());
        self::assertTrue($this->filesystem()->fileExists('submissions/old/file'));
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('invalidOptions')]
    public function testInvalidOptionsAreRejected(array $options, string $message): void
    {
        $tester = $this->tester('yiggle:hive:purge');

        self::assertSame(Command::INVALID, $tester->execute($options));
        self::assertStringContainsString($message, $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'form without older-than' => [[
            '--form' => 'a',
        ], '--form needs --older-than'];
        yield 'zero months' => [[
            '--older-than' => '0',
        ], 'at least 1'];
        yield 'not a number' => [[
            '--older-than' => 'soon',
        ], 'at least 1'];
    }

    public function testScheduledMessageRunsTheRetentionPurge(): void
    {
        $form = $this->persistForm('form', 3);
        $this->persistSubmission($form, 'old', '-4 months', SubmissionStatus::Completed);
        $this->persistSubmission($form, 'new', '-1 month');

        $handler = new PurgeExpiredSubmissionsHandler($this->purger(null), new NullLogger(), true);
        $handler(new PurgeExpiredSubmissions());

        $this->em->clear();
        self::assertSame(['new', 'old'], $this->remainingUuids());
        self::assertSame([], $this->em->find(Submission::class, 'old')?->getData());
    }

    public function testPersonalDataFindsNestedAddressesAndExportsThem(): void
    {
        $form = $this->persistForm('form', 0);
        $this->persistSubmission($form, 'match', '-1 day', data: [
            'contact' => [
                'email' => ' Ann@Example.com ',
            ],
        ]);
        $this->persistSubmission($form, 'nested', '-1 day', data: [
            'walkers' => [
                'items' => [
                    [
                        'name' => 'Bob',
                    ],
                    [
                        'mail' => 'ann@example.com',
                    ],
                ],
            ],
        ]);
        $this->persistSubmission($form, 'other', '-1 day', data: [
            'contact' => [
                'email' => 'joanne@example.com',
            ],
        ]);
        $export = sys_get_temp_dir() . '/hive_bundle/personal-data-' . bin2hex(random_bytes(4)) . '.json';

        $tester = $this->tester('yiggle:hive:personal-data');
        self::assertSame(Command::SUCCESS, $tester->execute([
            'email' => 'ANN@example.com',
            '--export' => $export,
        ]));

        self::assertStringContainsString('Wrote 2 submission(s)', $tester->getDisplay());
        $rows = json_decode((string) file_get_contents($export), true, flags: \JSON_THROW_ON_ERROR);
        unlink($export);
        self::assertIsArray($rows);
        self::assertSame(['match', 'nested'], array_column($rows, 'submission'));
        self::assertSame(['Form form', 'Form form'], array_column($rows, 'form'));
        $this->em->clear();
        self::assertSame(['match', 'nested', 'other'], $this->remainingUuids());
    }

    public function testPersonalDataDeletesAfterConfirmation(): void
    {
        $form = $this->persistForm('form', 0);
        $this->persistSubmission($form, 'match', '-1 day', data: [
            'email' => 'ann@example.com',
        ]);
        $this->persistSubmission($form, 'other', '-1 day', data: [
            'email' => 'bob@example.com',
        ]);
        $this->writeUpload('match');
        $this->writeUpload('other');

        $tester = $this->tester('yiggle:hive:personal-data');
        $tester->setInputs(['yes']);
        self::assertSame(Command::SUCCESS, $tester->execute([
            'email' => 'ann@example.com',
            '--delete' => true,
        ]));

        self::assertStringContainsString('Deleted 1 submission(s).', $tester->getDisplay());
        $this->em->clear();
        self::assertSame(['other'], $this->remainingUuids());
        self::assertFalse($this->filesystem()->fileExists('submissions/match/file'));
        self::assertTrue($this->filesystem()->fileExists('submissions/other/file'));
    }

    public function testErasingAHeldSubmissionKeepsItAsARecordWithoutAnswers(): void
    {
        $form = $this->persistForm('form', 0);
        $held = $this->persistSubmission($form, 'held', '-1 day', SubmissionStatus::Completed, [
            'email' => 'ann@example.com',
        ]);
        $free = $this->persistSubmission($form, 'free', '-1 day', SubmissionStatus::Completed, [
            'email' => 'ann@example.com',
        ]);
        $this->writeUpload('held');
        $hold = new class() implements SubmissionRecordHoldInterface {
            public function holds(SubmissionInterface $submission): bool
            {
                return $submission->getUuid() === 'held';
            }
        };
        $purger = $this->purger(null, [$hold]);

        self::assertFalse($purger->erase($held));
        self::assertTrue($purger->erase($free));
        $this->em->flush();

        $this->em->clear();
        self::assertSame(['held'], $this->remainingUuids());
        self::assertSame([], $this->em->find(Submission::class, 'held')?->getData());
        self::assertFalse($this->filesystem()->fileExists('submissions/held/file'));
    }

    public function testPersonalDataKeepsEverythingWhenDeletionIsDeclined(): void
    {
        $this->persistSubmission($this->persistForm('form', 0), 'match', '-1 day', data: [
            'email' => 'ann@example.com',
        ]);

        $tester = $this->tester('yiggle:hive:personal-data');
        $tester->setInputs(['no']);
        self::assertSame(Command::SUCCESS, $tester->execute([
            'email' => 'ann@example.com',
            '--delete' => true,
        ]));

        $this->em->clear();
        self::assertSame(['match'], $this->remainingUuids());
    }

    public function testPersonalDataFailsWhenTheExportCannotBeWritten(): void
    {
        $this->persistSubmission($this->persistForm('form', 0), 'match', '-1 day', data: [
            'email' => 'ann@example.com',
        ]);

        $tester = $this->tester('yiggle:hive:personal-data');
        self::assertSame(Command::FAILURE, $tester->execute([
            'email' => 'ann@example.com',
            '--export' => sys_get_temp_dir() . '/no-such-directory-' . bin2hex(random_bytes(4)) . '/ann.json',
        ]));
        self::assertStringContainsString('Could not write', $tester->getDisplay());
    }

    public function testPersonalDataRejectsAnInvalidAddress(): void
    {
        $tester = $this->tester('yiggle:hive:personal-data');

        self::assertSame(Command::INVALID, $tester->execute([
            'email' => 'not-an-address',
        ]));
        self::assertStringContainsString('Pass a valid e-mail address.', $tester->getDisplay());
    }

    /**
     * @param list<SubmissionRecordHoldInterface> $holds
     */
    private function purger(?int $defaultMonths, array $holds = []): SubmissionPurger
    {
        $container = self::getContainer();
        $submissions = $container->get(SubmissionRepository::class);
        $forms = $container->get(FormRepositoryInterface::class);
        $storage = $container->get(FileStorageInterface::class);
        self::assertInstanceOf(SubmissionRepository::class, $submissions);
        self::assertInstanceOf(FormRepositoryInterface::class, $forms);
        self::assertInstanceOf(FileStorageInterface::class, $storage);

        return new SubmissionPurger($submissions, $forms, $storage, $this->em, $defaultMonths, $holds);
    }

    private function tester(string $name): CommandTester
    {
        return new CommandTester(new Application(static::$kernel ?? self::bootKernel())->find($name));
    }

    private function persistForm(string $uuid, ?int $retentionMonths): Form
    {
        $form = new Form($uuid);
        $form->rename('Form ' . $uuid);
        $form->keepSubmissionsFor($retentionMonths);
        $this->em->persist($form);
        $this->em->flush();

        return $form;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function persistSubmission(
        Form $form,
        string $uuid,
        string $age,
        SubmissionStatus $status = SubmissionStatus::AwaitingPayment,
        array $data = [
            'name' => 'Ann',
        ],
        ?int $totalMinor = null,
        ?string $returnUrl = null,
    ): Submission {
        $submission = new Submission($form, $uuid);
        $submission->recordAnswers($data, SearchText::none(), AnswerKeys::none());
        if ($totalMinor !== null) {
            $submission->price($totalMinor, 'EUR');
        }
        $submission->returnTo($returnUrl);
        \Yiggle\Hive\Tests\Support\Submission\SubmissionStatuses::put($submission, $status);
        $this->em->persist($submission);
        $this->em->flush();

        // createdAt has no setter; backdate it in the database and on the managed entity.
        $this->em->createQuery(\sprintf('UPDATE %s s SET s.createdAt = :createdAt WHERE s.uuid = :uuid', Submission::class))
            ->setParameter('createdAt', new \DateTimeImmutable($age))
            ->setParameter('uuid', $uuid)
            ->execute();
        $this->em->refresh($submission);

        return $submission;
    }

    /**
     * @return list<string>
     */
    private function remainingUuids(): array
    {
        $uuids = array_map(
            static fn (Submission $submission): string => $submission->getUuid(),
            $this->em->getRepository(Submission::class)->findAll(),
        );
        sort($uuids);

        return $uuids;
    }

    private function writeUpload(string $submissionUuid): void
    {
        $this->filesystem()->write('submissions/' . $submissionUuid . '/file', 'content');
    }

    private function filesystem(): FilesystemOperator
    {
        $filesystem = self::getContainer()->get('yiggle_hive.uploads.filesystem');
        self::assertInstanceOf(FilesystemOperator::class, $filesystem);

        return $filesystem;
    }
}
