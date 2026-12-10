<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceRendererInterface;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Ordering\UserInterface\Http\InvoiceResponse;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * Downloads an invoice or credit note from the inbox, for editors who may view the submissions of its form.
 *
 * @internal
 */
#[AsController]
final readonly class InvoiceAdminController implements SecuredControllerInterface
{
    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private InvoiceRendererInterface $renderer,
        private FormAccessInterface $formAccess,
    ) {
    }

    #[Route('/admin/api/hive/invoices/{id}', name: 'hive_invoice_download', methods: ['GET'])]
    public function download(string $id, Request $request): Response
    {
        $invoice = $this->invoices->find($id) ?? throw new NotFoundHttpException();
        $form = $invoice->getOrder()?->getSubmission()->getForm() ?? throw new NotFoundHttpException();
        $this->formAccess->isGranted($form->getUuid(), SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();

        return InvoiceResponse::attachment($this->renderer->render($invoice, $request->getLocale()));
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return SubmissionAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
