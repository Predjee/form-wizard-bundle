<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Captcha;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Yiggle\FormWizardBundle\Submission\Application\Security\CaptchaVerifierInterface;

/**
 * @internal Cloudflare Turnstile, registered when `spam_protection.captcha.provider` is "turnstile".
 */
final readonly class TurnstileCaptchaVerifier implements CaptchaVerifierInterface
{
    private const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $siteKey,
        private string $secretKey,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[\Override]
    public function responseField(): string
    {
        return 'cf-turnstile-response';
    }

    #[\Override]
    public function widgetTemplate(): string
    {
        return '@YiggleFormWizard/components/wizard/captcha/_turnstile.html.twig';
    }

    #[\Override]
    public function siteKey(): string
    {
        return $this->siteKey;
    }

    #[\Override]
    public function verify(string $token, ?string $clientIp): bool
    {
        if ($token === '' || \strlen($token) > 2048) {
            return false;
        }

        try {
            $result = $this->httpClient->request('POST', self::VERIFY_URL, [
                'body' => array_filter([
                    'secret' => $this->secretKey,
                    'response' => $token,
                    'remoteip' => $clientIp,
                ]),
                'timeout' => 5,
            ])->toArray(false);
        } catch (ExceptionInterface $exception) {
            $this->logger->error('Form wizard: the captcha could not be verified.', [
                'exception' => $exception,
            ]);

            return false;
        }

        return ($result['success'] ?? false) === true;
    }
}
