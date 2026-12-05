<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Website;

use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Lets a customer pay again from a status mail. Opening the link only shows a button, so link scanners
 * in mail clients cannot start payments.
 *
 * @internal
 */
final class PaymentRetryController extends AbstractController
{
    public function __construct(
        private readonly WizardSubmissionRepositoryInterface $submissions,
        private readonly WizardPaymentInitiatorInterface $paymentInitiator,
        #[Autowire(service: 'yiggle_form_wizard.uri_signer')]
        private readonly UriSigner $uriSigner,
        private readonly LoggerInterface $logger,
        private readonly FormPaymentSettingsRepositoryInterface $paymentSettings,
        private readonly PaymentMailTypes $mailTypes,
        private readonly StoredReceiptsInterface $receipts,
    ) {
    }

    #[Route('/_wizard/pay/{submission}', name: 'fw_wizard_pay', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $submission): Response
    {
        $found = $this->uriSigner->checkRequest($request) ? $this->submissions->findByUuid($submission) : null;
        if ($found === null) {
            throw new NotFoundHttpException();
        }

        $wizard = $found->getForm();
        $payable = $this->paymentSettings->settingsFor($wizard)->getPaymentProvider() !== null
            && ($this->mailTypes->appliesToSubmission(StatusMailType::PaymentFailed, $found) || $this->mailTypes->appliesToSubmission(StatusMailType::PaymentReminder, $found));
        $failed = false;
        $soldOut = false;

        // The page has no form token (hosts override its template), so a POST must come from this site.
        if ($request->isMethod('POST') && ! $this->isSameOrigin($request)) {
            throw new AccessDeniedHttpException();
        }

        if ($payable && $request->isMethod('POST')) {
            try {
                return $this->redirect($this->paymentInitiator->startPayment($wizard, $found), Response::HTTP_SEE_OTHER);
            } catch (CapacityExceeded) {
                // Checked again on retry (FW-991): the places were taken while the payment was open.
                $soldOut = true;
                $payable = false;
            } catch (\Throwable $exception) {
                $this->logger->error('Could not restart the payment.', [
                    'exception' => $exception,
                ]);
                $failed = true;
            }
        }

        return $this->render('@YiggleFormWizard/commerce/payment/retry.html.twig', [
            'wizard' => $wizard,
            'submission' => $found,
            'receipt' => $payable ? $this->receipts->find($found) : null,
            'payable' => $payable,
            'failed' => $failed,
            'soldOut' => $soldOut,
            'action' => $request->getUri(),
        ]);
    }

    private function isSameOrigin(Request $request): bool
    {
        $source = $request->headers->get('Origin') ?? $request->headers->get('Referer');
        if ($source === null || $source === '' || $source === 'null') {
            return false;
        }
        $parts = parse_url($source);

        return \is_array($parts)
            // Host only: behind a TLS proxy without trusted_proxies the scheme seen here may differ.
            && strcasecmp((string) ($parts['host'] ?? ''), $request->getHost()) === 0;
    }
}
