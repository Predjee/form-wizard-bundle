<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Security;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

/**
 * @internal Utility service for generating signed return URLs for payment providers.
 *           Not intended for public extension.
 */
final readonly class ReturnUrlService implements ReturnUrlServiceInterface
{
    public function __construct(
        private UriSigner $uriSigner,
        private LoggerInterface $logger,
    ) {
    }

    public function normalize(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || str_contains($url, '\\') || preg_match('/[\\x00-\\x1F\\x7F]/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            if (str_starts_with($url, '//') || isset($parts['scheme'], $parts['host'])) {
                return null;
            }

            return $url;
        }

        if (
            ! isset($parts['scheme'], $parts['host'])
            || ! \in_array(strtolower($parts['scheme']), ['http', 'https'], true)
        ) {
            return null;
        }

        return $url;
    }

    public function resolveReturnTo(Request $request): ?string
    {
        $candidate = $request->query->get('return_to') ?? $request->headers->get('referer');

        if (! \is_string($candidate)) {
            return null;
        }

        $candidate = $this->normalize($candidate);
        if ($candidate === null) {
            return null;
        }

        return str_starts_with($candidate, '/') || $this->isSameHostAbsoluteUrl($candidate, $request)
            ? $candidate
            : null;
    }

    public function buildSignedFinalUrl(string $returnUrl, string $submissionUuid, string $wizardId): string
    {
        $url = $returnUrl
            . (str_contains($returnUrl, '?') ? '&' : '?')
            . http_build_query([
                'fw_submission' => $submissionUuid,
                'fw_wizard_id' => $wizardId,
            ]);

        $signed = $this->uriSigner->sign($url);

        $this->logger->debug('buildSignedFinalUrl', [
            'input' => $url,
            'signed' => $signed,
        ]);

        return $signed;
    }

    public function isValidSignedReturnUrl(string $signedUrl, Request $request): bool
    {
        $this->logger->debug('isValidSignedReturnUrl', [
            'signedUrl' => $signedUrl,
            'checkRequest' => $this->uriSigner->checkRequest($request),
            'check' => $this->uriSigner->check($signedUrl),
            'sameHost' => $this->isSameHostAbsoluteUrl($signedUrl, $request),
        ]);

        return $this->isSameHostAbsoluteUrl($signedUrl, $request)
            && $this->uriSigner->checkRequest($request);
    }

    public function isSameHostAbsoluteUrl(string $url, Request $request): bool
    {
        $url = $this->normalize($url);
        if ($url === null || str_starts_with($url, '/')) {
            return false;
        }

        $parts = parse_url($url);

        return $parts
            && isset($parts['scheme'], $parts['host'])
            && \in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && strcasecmp($parts['host'], $request->getHost()) === 0;
    }
}
