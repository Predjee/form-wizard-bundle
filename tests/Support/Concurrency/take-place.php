<?php

declare(strict_types=1);

// One visitor for CapacityLockMySqlTest: at the shared start moment, takes the single place of the form inside
// DoctrineCapacityCounter::exclusively when it is still free. Prints "taken" or "full".

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\DoctrineCapacityCounter;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;

require __DIR__ . '/../../../vendor/autoload.php';

[, $formUuid, $submissionUuid, $startAt] = $_SERVER['argv'];

$kernel = new MySqlTestKernel('test', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
assert($em instanceof EntityManagerInterface);
$counter = new DoctrineCapacityCounter($em);
$form = $em->find(WizardForm::class, $formUuid);
assert($form instanceof WizardForm);

time_sleep_until((float) $startAt);

echo $counter->exclusively($form, static function () use ($em, $counter, $form, $submissionUuid): string {
    if ($counter->countTaken($form->getUuid(), new DateTimeImmutable('-1 hour')) > 0) {
        return 'full';
    }
    // Gives the other visitor time to count as well, which only the lock prevents.
    usleep(500_000);
    $em->persist(new WizardSubmission($submissionUuid)->setForm($form)->setData([])->setStatus(SubmissionStatus::Completed));
    $em->flush();

    return 'taken';
});

$kernel->shutdown();
