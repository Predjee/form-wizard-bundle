<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Submission\Application\Security\UrlOrigin;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal Mails are sent from a worker without a request, so the host comes from the page the form was filled in on.
 */
final readonly class PaymentRetryUrlGenerator implements PaymentRetryUrlGeneratorInterface
{
    public const string VALIDITY = 'P14D';

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        #[Autowire(service: 'yiggle_form_wizard.uri_signer')]
        private UriSigner $uriSigner,
    ) {
    }

    public function generate(WizardSubmissionInterface $submission): ?string
    {
        $origin = UrlOrigin::of($submission->getReturnUrl());
        if ($origin === null) {
            return null;
        }

        $path = $this->urlGenerator->generate('fw_wizard_pay', [
            'submission' => $submission->getUuid(),
        ]);

        return $this->uriSigner->sign($origin . $path, new \DateInterval(self::VALIDITY));
    }
}
