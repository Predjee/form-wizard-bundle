<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Security;

/**
 * Optional captcha on the last step of forms that have "Ask for a captcha" switched on. Register one
 * implementation as a service; the bundle ships Cloudflare Turnstile (`spam_protection.captcha`).
 *
 * @api
 */
interface CaptchaVerifierInterface
{
    /**
     * Name of the POST field the widget puts its token in.
     */
    public function responseField(): string;

    /**
     * Twig template rendering the widget; it receives `site_key`.
     */
    public function widgetTemplate(): string;

    public function siteKey(): string;

    /**
     * Never throws: an unreachable verification service counts as a failed check.
     */
    public function verify(string $token, ?string $clientIp): bool;
}
