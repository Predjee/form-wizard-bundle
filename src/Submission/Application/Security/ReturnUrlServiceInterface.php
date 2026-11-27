<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Security;

/**
 * Validates and signs the URLs a visitor returns to. Takes plain values, so the caller reads them from the request.
 *
 * @api replace the service to change how return URLs are validated and signed
 */
interface ReturnUrlServiceInterface
{
    public function normalize(string $url): ?string;

    /**
     * The first candidate that is a relative path or an absolute URL on `$host`.
     */
    public function resolveReturnTo(string $host, ?string ...$candidates): ?string;

    public function buildSignedFinalUrl(string $returnUrl, string $submissionUuid, string $wizardId): string;

    /**
     * Whether `$uri`, the full URL of the current request, is a signed return URL on `$host` that has not expired.
     */
    public function isValidSignedReturnUrl(string $uri, string $host): bool;

    public function isSameHostAbsoluteUrl(string $url, string $host): bool;
}
