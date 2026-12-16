<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Security;

/**
 * Takes plain values, so the caller reads them from the request.
 *
 * @api replace the service to change how return URLs are validated and signed
 */
interface ReturnUrlServiceInterface
{
    public function normalize(string $url): ?string;

    /**
     * A relative path or an absolute URL on `$host`.
     */
    public function resolveReturnTo(string $host, ?string ...$candidates): ?string;

    public function buildSignedFinalUrl(string $returnUrl, string $submissionUuid, string $formId): string;

    /**
     * `$uri` is the full URL of the current request.
     */
    public function isValidSignedReturnUrl(string $uri, string $host): bool;

    public function isSameHostAbsoluteUrl(string $url, string $host): bool;
}
