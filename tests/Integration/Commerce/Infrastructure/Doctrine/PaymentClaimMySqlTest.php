<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Commerce\Infrastructure\Doctrine;

use Yiggle\Hive\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\Hive\Tests\Support\Concurrency\ParallelProcesses;

/**
 * The webhook and the customer's return claim the same paid payment at the same moment (FW-967): the conditional
 * update of SubmissionPaymentRepository::claimTransition lets only one of them run the follow-ups.
 */
final class PaymentClaimMySqlTest extends MySqlConcurrencyTestCase
{
    private const string REQUEST = __DIR__ . '/../../../../Support/Concurrency/claim-payment.php';

    private const string PAYMENT = '0192e7a0-0000-7000-8000-00000000f967';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $form = new WizardForm('form')->setTitle('Paid form');
        $submission = new WizardSubmission('submission')->setForm($form)->setData([])->setStatus(SubmissionStatus::AwaitingPayment);
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->persist(new SubmissionPayment($submission, 1000, 'EUR', 'test', self::PAYMENT));
        $this->em->flush();
    }

    public function testOnlyOneOfTwoSimultaneousRequestsClaimsThePayment(): void
    {
        $results = ParallelProcesses::run(self::REQUEST, [[self::PAYMENT], [self::PAYMENT]], ['claimed', 'refused']);

        self::assertSame(['claimed', 'refused'], $results);
        self::assertSame('completed', $this->connection->fetchOne('SELECT status FROM hive_submission_payment WHERE id = ?', [self::PAYMENT]));
    }
}
