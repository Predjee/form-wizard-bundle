<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\FormWizardBundle\Application\Contract\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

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
        $parts = parse_url((string) $submission->getReturnUrlSigned());
        if (! \is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! \in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path = $this->urlGenerator->generate('fw_wizard_pay', [
            'submission' => $submission->getUuid(),
        ]);

        return $this->uriSigner->sign($origin . $path, new \DateInterval(self::VALIDITY));
    }
}
