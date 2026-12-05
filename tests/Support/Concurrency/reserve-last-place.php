<?php

declare(strict_types=1);

// One visitor for ReservationLockMySqlTest: at the shared start moment, places a submission and reserves the last
// place of the form the way the wizard does, through CapacityService::guard and SubmissionReservations. Prints
// "taken" or "full".

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Availability\FormPlacesAvailability;
use Yiggle\FormWizardBundle\Submission\Application\Availability\SubmissionReservations;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\DoctrineCapacityCounter;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\ReservationRepository;
use Yiggle\FormWizardBundle\Tests\Kernel\MySqlTestKernel;

require __DIR__ . '/../../../vendor/autoload.php';

[, $formUuid, $submissionUuid, $startAt] = $_SERVER['argv'];

$kernel = new MySqlTestKernel('test', false);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
assert($container instanceof Psr\Container\ContainerInterface);
$em = $container->get('doctrine.orm.entity_manager');
assert($em instanceof EntityManagerInterface);
$forms = $container->get(WizardFormRepositoryInterface::class);
$submissions = $container->get(WizardSubmissionRepositoryInterface::class);
assert($forms instanceof WizardFormRepositoryInterface && $submissions instanceof WizardSubmissionRepositoryInterface);

$capacity = new CapacityService(new DoctrineCapacityCounter($em));
$repository = new ReservationRepository($em);
$reservations = new SubmissionReservations($capacity, $repository, [new FormPlacesAvailability($capacity, $forms, $submissions, $repository)]);
$form = $em->find(WizardForm::class, $formUuid);
assert($form instanceof WizardForm);

time_sleep_until((float) $startAt);

try {
    echo $capacity->guard($form, [], static function () use ($em, $form, $submissionUuid, $reservations): string {
        // Gives the other visitor time to count as well, which only the lock prevents.
        usleep(500_000);
        $submission = new WizardSubmission($submissionUuid)->setForm($form)->setData([])->setStatus(SubmissionStatus::AwaitingPayment);
        $em->persist($submission);
        $em->flush();
        $reservations->place($form, $submission, []);

        return 'taken';
    });
} catch (CapacityExceeded) {
    echo 'full';
}

$kernel->shutdown();
