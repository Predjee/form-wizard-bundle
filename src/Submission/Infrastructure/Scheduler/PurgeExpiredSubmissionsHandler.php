<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Scheduler;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Submission\Application\Message\PurgeExpiredSubmissions;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\SubmissionPurger;

/**
 * @internal
 */
#[AsMessageHandler]
final readonly class PurgeExpiredSubmissionsHandler
{
    public function __construct(
        private SubmissionPurger $purger,
        private LoggerInterface $logger,
        #[Autowire(param: 'yiggle_form_wizard.retention.anonymize_paid')]
        private bool $anonymizePaid = false,
    ) {
    }

    public function __invoke(PurgeExpiredSubmissions $message): void
    {
        $result = $this->purger->purgeExpired($this->anonymizePaid);
        $this->logger->info('Form wizard: retention run finished.', $result);
    }
}
