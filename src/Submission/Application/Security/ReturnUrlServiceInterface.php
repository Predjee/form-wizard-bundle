<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Security;

use Symfony\Component\HttpFoundation\Request;

interface ReturnUrlServiceInterface
{
    public function normalize(string $url): ?string;

    public function resolveReturnTo(Request $request): ?string;

    public function buildSignedFinalUrl(string $returnUrl, string $submissionUuid, string $wizardId): string;

    public function isValidSignedReturnUrl(string $signedUrl, Request $request): bool;

    public function isSameHostAbsoluteUrl(string $url, Request $request): bool;
}
