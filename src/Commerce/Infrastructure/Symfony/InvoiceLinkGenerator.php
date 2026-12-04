<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Invoice\InvoiceLinkGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Submission\Application\Security\UrlOrigin;

/**
 * The signature covers the invoice and its order, so a link opens that one document only, and it expires. Mails are
 * sent from a worker without a request, so the host comes from the page the form was filled in on.
 *
 * @internal
 */
final readonly class InvoiceLinkGenerator implements InvoiceLinkGeneratorInterface
{
    public const string VALIDITY = 'P30D';

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(service: 'yiggle_form_wizard.uri_signer')]
        private UriSigner $uriSigner,
    ) {
    }

    #[\Override]
    public function generate(Invoice $invoice): ?string
    {
        $order = $invoice->getOrder();
        $origin = $order === null ? null : UrlOrigin::of($order->getSubmission()->getReturnUrl());
        if ($order === null || $origin === null) {
            return null;
        }

        $path = $this->urlGenerator->generate('fw_wizard_invoice', [
            'invoice' => $invoice->getId(),
            'order' => $order->getId(),
        ]);

        return $this->uriSigner->sign($origin . $path, new \DateInterval(self::VALIDITY));
    }
}
