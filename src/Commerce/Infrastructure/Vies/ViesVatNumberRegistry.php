<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Vies;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\VatNumberRegistration;
use Yiggle\FormWizardBundle\Commerce\Application\Tax\VatNumberRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Shop\VatNumber;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;

/**
 * Asks the European Commission's VIES service whether a VAT number is registered. Answers are cached, so the live
 * receipt, the step check and the order ask once; only real requests count against the visitor's IP address.
 *
 * @internal
 */
final readonly class ViesVatNumberRegistry implements VatNumberRegistryInterface
{
    // A fixed host: the number only ever goes into the request body, never into the URL.
    private const string URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

    private const float TIMEOUT = 5.0;

    private const string BUCKET = 'vies';

    private const array CACHE_SECONDS = [
        'registered' => 86400,
        'not_registered' => 3600,
        // A register that is down is not asked again by every refresh of the receipt.
        'unknown' => 60,
    ];

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
        private AttemptLimiter $limiter,
        private RequestStack $requestStack,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.max_vat_checks')]
        private int $maxChecks = 10,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.interval')]
        private int $interval = 3600,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[\Override]
    public function lookup(VatNumber $number): VatNumberRegistration
    {
        $item = $this->cache->getItem('yiggle_fw_vies_' . hash('sha256', $number->value));
        $cached = $item->isHit() ? $item->get() : null;
        if (\is_string($cached) && \array_key_exists($cached, self::CACHE_SECONDS)) {
            return self::registration($cached);
        }

        $client = $this->requestStack->getCurrentRequest()?->getClientIp();
        if ($client !== null && ! $this->limiter->attempt(self::BUCKET, $client, $this->maxChecks, $this->interval)) {
            return VatNumberRegistration::Unknown;
        }

        $answer = $this->ask($number);
        $item->set($answer);
        $item->expiresAfter(self::CACHE_SECONDS[$answer]);
        $this->cache->save($item);

        return self::registration($answer);
    }

    /**
     * @return 'registered'|'not_registered'|'unknown'
     */
    private function ask(VatNumber $number): string
    {
        try {
            $result = $this->httpClient->request('POST', self::URL, [
                'json' => [
                    'countryCode' => substr($number->value, 0, 2),
                    'vatNumber' => $number->nationalNumber(),
                ],
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
                'max_redirects' => 0,
            ])->toArray();
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('Form wizard: the EU VAT register (VIES) could not be reached.', [
                'exception' => $exception,
            ]);

            return 'unknown';
        }

        $error = $result['userError'] ?? null;
        if (($result['valid'] ?? null) === true) {
            return 'registered';
        }
        if (($result['valid'] ?? null) === false && ($error === null || $error === 'INVALID')) {
            return 'not_registered';
        }

        $this->logger->warning('Form wizard: the EU VAT register (VIES) gave no answer.', [
            'error' => \is_string($error) ? $error : null,
        ]);

        return 'unknown';
    }

    private static function registration(string $answer): VatNumberRegistration
    {
        return match ($answer) {
            'registered' => VatNumberRegistration::Registered,
            'not_registered' => VatNumberRegistration::NotRegistered,
            default => VatNumberRegistration::Unknown,
        };
    }
}
