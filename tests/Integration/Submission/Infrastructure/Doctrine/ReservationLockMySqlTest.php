<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Submission\Infrastructure\Doctrine;

use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Support\Concurrency\MySqlConcurrencyTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Concurrency\ParallelProcesses;

/**
 * Two visitors reserve the last place of a form at the same moment (FW-991): the form lock lets only one of them
 * place a submission with a reservation, so the last place is never sold twice.
 */
final class ReservationLockMySqlTest extends MySqlConcurrencyTestCase
{
    private const string VISITOR = __DIR__ . '/../../../../Support/Concurrency/reserve-last-place.php';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->em->persist(new WizardForm('form')->setTitle('Last place')->setAvailabilitySettings(new AvailabilitySettings(maxRegistrations: 1)));
        $this->em->flush();
    }

    public function testOnlyOneOfTwoSimultaneousVisitorsReservesTheLastPlace(): void
    {
        $results = ParallelProcesses::run(self::VISITOR, [['form', 'visitor-a'], ['form', 'visitor-b']], ['taken', 'full']);

        self::assertSame(['full', 'taken'], $results);
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM fw_submission WHERE form_uuid = 'form'"));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM fw_reservations WHERE item_reference = 'form:form' AND state = 'held'"));
    }
}
