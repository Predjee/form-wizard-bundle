<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Website;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentStatusProcessor;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Submission\Application\Security\ReturnUrlServiceInterface;

/**
 * @internal Checkout page of the fake payment provider (development and CI only).
 */
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly SubmissionPaymentRepositoryInterface $payments,
        private readonly PaymentStatusProcessor $processor,
        private readonly ReturnUrlServiceInterface $returnUrlService,
        #[Autowire(service: 'yiggle_form_wizard.uri_signer')]
        private readonly UriSigner $uriSigner,
        private readonly ?FakePaymentProvider $provider = null,
    ) {
    }

    #[Route('/_wizard/fake-payment/{reference}', name: 'fw_fake_payment', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $reference): Response
    {
        $payment = $this->provider !== null && $this->uriSigner->checkRequest($request)
            ? $this->payments->findByProviderReference($reference)
            : null;
        if ($payment === null || $payment->getProvider() !== FakePaymentProvider::ALIAS) {
            throw new NotFoundHttpException();
        }
        $submission = $payment->getSubmission();

        $outcome = FakePaymentProvider::OUTCOMES[(string) $request->request->get('outcome')] ?? null;
        if ($request->isMethod('POST') && $outcome !== null) {
            $this->provider?->choose($reference, $outcome);
            $this->processor->processByTransactionId(FakePaymentProvider::ALIAS, $reference);

            $returnUrl = $submission->getReturnUrl();
            if ($returnUrl !== null && $returnUrl !== '') {
                return $this->redirect(
                    $this->returnUrlService->buildSignedFinalUrl($returnUrl, $submission->getUuid(), $submission->getForm()->getUuid()),
                    Response::HTTP_SEE_OTHER,
                );
            }
        }

        return $this->render('@YiggleFormWizard/commerce/payment/fake.html.twig', [
            'wizard' => $submission->getForm(),
            'submission' => $submission,
            'outcomes' => array_keys(FakePaymentProvider::OUTCOMES),
            'action' => $request->getUri(),
        ]);
    }
}
