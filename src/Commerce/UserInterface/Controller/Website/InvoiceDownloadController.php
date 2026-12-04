<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Website;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Commerce\Application\Invoice\InvoiceRendererInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Http\InvoiceResponse;

/**
 * The customer's invoice behind the signed link from their mail. A link that is changed, expired, or names another
 * order is not found, so nobody learns which invoices exist.
 *
 * @internal
 */
#[AsController]
final readonly class InvoiceDownloadController
{
    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private InvoiceRendererInterface $renderer,
        #[Autowire(service: 'yiggle_form_wizard.uri_signer')]
        private UriSigner $uriSigner,
    ) {
    }

    #[Route('/_wizard/invoice/{invoice}', name: 'fw_wizard_invoice', methods: ['GET'])]
    public function __invoke(Request $request, string $invoice): Response
    {
        $found = $this->uriSigner->checkRequest($request) ? $this->invoices->find($invoice) : null;
        $order = $found?->getOrder();
        if ($found === null || $order === null || $order->getId() !== $request->query->getString('order')) {
            throw new NotFoundHttpException();
        }

        return InvoiceResponse::inline($this->renderer->render($found, $request->getLocale()));
    }
}
