<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\UserInterface\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Yiggle\Hive\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\Hive\Shared\Application\Url\WizardQuery;
use Yiggle\Hive\Submission\Application\Completion\CompletionStatus;
use Yiggle\Hive\Submission\Application\Completion\WizardCompletionStateInterface;
use Yiggle\Hive\Submission\Application\Security\ReturnUrlServiceInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * When a customer comes back from paying, refreshes the payment status, remembers it for the wizard and redirects to
 * the same page without the return link's parameters.
 *
 * @internal
 */
#[AsEventListener(event: RequestEvent::class, priority: 10)]
final readonly class WizardReturnListener
{
    public function __construct(
        private ReturnUrlServiceInterface $returnUrlService,
        private WizardCompletionStateInterface $completionState,
        private LoggerInterface $logger,
        private PaymentCompletionGate $completionGate,
        private WizardSubmissionRepositoryInterface $submissions,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $submission = $event->isMainRequest() ? $this->returningSubmission($request) : null;
        if ($submission === null) {
            return;
        }

        try {
            $status = $this->completionGate->status($submission);
        } catch (\Throwable $exception) {
            $this->logger->error('Could not refresh payment status.', [
                'exception' => $exception,
            ]);
            $status = CompletionStatus::Pending;
        }
        $this->completionState->markHeldResult($submission->getForm()->getUuid(), $submission->getUuid(), $status);

        $event->setResponse(new RedirectResponse($this->withoutReturnParameters($request)));
    }

    /**
     * The submission a validly signed return link names, when it belongs to the wizard the link names.
     */
    private function returningSubmission(Request $request): ?WizardSubmissionInterface
    {
        $wizardId = $request->query->getString(WizardQuery::WIZARD_ID);
        $submissionUuid = $request->query->getString(WizardQuery::SUBMISSION);
        if ($wizardId === '' || $submissionUuid === '' || ! $this->returnUrlService->isValidSignedReturnUrl($request->getUri(), $request->getHost())) {
            return null;
        }
        $submission = $this->submissions->findByUuid($submissionUuid);

        return $submission !== null && $submission->getForm()->getUuid() === $wizardId ? $submission : null;
    }

    /**
     * The page the customer returns to, without the link's own parameters, so a reload shows the result once more
     * instead of handling the return again.
     */
    private function withoutReturnParameters(Request $request): string
    {
        $params = array_diff_key($request->query->all(), array_flip([WizardQuery::SUBMISSION, WizardQuery::WIZARD_ID, WizardQuery::SIGNATURE, WizardQuery::EXPIRATION]));
        $url = $request->getSchemeAndHttpHost() . $request->getBaseUrl() . $request->getPathInfo();

        return $params === [] ? $url : $url . '?' . http_build_query($params);
    }
}
