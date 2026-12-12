<?php

declare(strict_types=1);

// One visitor for ReservationLockMySqlTest: at the shared start moment, places a submission and reserves the last
// place of the form the way the wizard does, through CapacityService::guard and SubmissionReservations. Prints
// "taken" or "full".

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Availability\FormPlacesAvailability;
use Yiggle\Hive\Submission\Application\Availability\SubmissionReservations;
use Yiggle\Hive\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\DoctrineCapacityCounter;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\ReservationRepository;
use Yiggle\Hive\Tests\Kernel\MySqlTestKernel;

require __DIR__ . '/../../../vendor/autoload.php';

[, $formUuid, $submissionUuid, $startAt] = $_SERVER['argv'];

$kernel = new MySqlTestKernel('test', false);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
assert($container instanceof Psr\Container\ContainerInterface);
$em = $container->get('doctrine.orm.entity_manager');
assert($em instanceof EntityManagerInterface);
$forms = $container->get(FormRepositoryInterface::class);
$submissions = $container->get(SubmissionRepositoryInterface::class);
assert($forms instanceof FormRepositoryInterface && $submissions instanceof SubmissionRepositoryInterface);

$capacity = new CapacityService(new DoctrineCapacityCounter($em));
$repository = new ReservationRepository($em);
$reservations = new SubmissionReservations($capacity, $repository, [new FormPlacesAvailability($capacity, $forms, $submissions, $repository)]);
$form = $em->find(Form::class, $formUuid);
assert($form instanceof Form);

time_sleep_until((float) $startAt);

try {
    echo $capacity->guard($form, [], static function () use ($em, $form, $submissionUuid, $reservations): string {
        // Gives the other visitor time to count as well, which only the lock prevents.
        usleep(500_000);
        $submission = new Submission($form, $submissionUuid);
        $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
        $submission->awaitPayment();
        $em->persist($submission);
        $em->flush();
        $reservations->place($form, $submission, []);

        return 'taken';
    });
} catch (CapacityExceeded) {
    echo 'full';
}

$kernel->shutdown();
