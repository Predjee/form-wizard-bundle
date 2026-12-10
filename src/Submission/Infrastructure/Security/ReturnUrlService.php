<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Security;

use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\Hive\Shared\Application\Url\SubmissionFlowQuery;
use Yiggle\Hive\Submission\Application\Security\ReturnUrlServiceInterface;

/**
 * @internal Utility service for generating signed return URLs for payment providers.
 *           Not intended for public extension.
 */
final readonly class ReturnUrlService implements ReturnUrlServiceInterface
{
    public function __construct(
        private UriSigner $uriSigner,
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

    public function resolveReturnTo(string $host, ?string ...$candidates): ?string
    {
        foreach ($candidates as $candidate) {
            $candidate = $candidate === null ? null : $this->normalize($candidate);
            if ($candidate !== null && (str_starts_with($candidate, '/') || $this->isSameHostAbsoluteUrl($candidate, $host))) {
                return $candidate;
            }
        }

        return null;
    }

    public function buildSignedFinalUrl(string $returnUrl, string $submissionUuid, string $wizardId): string
    {
        $url = $returnUrl
            . (str_contains($returnUrl, '?') ? '&' : '?')
            . http_build_query([
                SubmissionFlowQuery::SUBMISSION => $submissionUuid,
                SubmissionFlowQuery::WIZARD_ID => $wizardId,
            ]);

        return $this->uriSigner->sign($url, new \DateInterval('PT24H'));
    }

    public function isValidSignedReturnUrl(string $uri, string $host): bool
    {
        parse_str((string) parse_url($uri, \PHP_URL_QUERY), $query);

        return isset($query[SubmissionFlowQuery::EXPIRATION])
            && $this->isSameHostAbsoluteUrl($uri, $host)
            && $this->uriSigner->check($uri);
    }

    public function isSameHostAbsoluteUrl(string $url, string $host): bool
    {
        $url = $this->normalize($url);
        if ($url === null || str_starts_with($url, '/')) {
            return false;
        }

        $parts = parse_url($url);

        return $parts
            && isset($parts['scheme'], $parts['host'])
            && \in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && strcasecmp($parts['host'], $host) === 0;
    }
}
