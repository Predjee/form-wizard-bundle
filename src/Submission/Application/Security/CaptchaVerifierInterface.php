<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Security;

/**
 * For forms with "Ask for a captcha" on. Register one implementation; the bundle ships Cloudflare Turnstile
 * (`spam_protection.captcha`).
 *
 * @api
 */
interface CaptchaVerifierInterface
{
    /**
     * The POST field the widget puts its token in.
     */
    public function responseField(): string;

    /**
     * It receives `site_key`.
     */
    public function widgetTemplate(): string;

    public function siteKey(): string;

    /**
     * Never throws: an unreachable verification service counts as a failed check.
     */
    public function verify(string $token, ?string $clientIp): bool;
}
