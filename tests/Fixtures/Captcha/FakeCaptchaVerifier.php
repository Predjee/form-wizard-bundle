<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Captcha;

use Yiggle\Hive\Submission\Application\Security\CaptchaVerifierInterface;

/**
 * Stands in for Turnstile: the widget is a plain field, and only VALID_TOKEN passes.
 */
final readonly class FakeCaptchaVerifier implements CaptchaVerifierInterface
{
    public const string FIELD = 'fake-captcha-response';

    public const string VALID_TOKEN = 'human';

    #[\Override]
    public function responseField(): string
    {
        return self::FIELD;
    }

    #[\Override]
    public function widgetTemplate(): string
    {
        return 'captcha/fake.html.twig';
    }

    #[\Override]
    public function siteKey(): string
    {
        return 'test-site-key';
    }

    #[\Override]
    public function verify(string $token, ?string $clientIp): bool
    {
        return $token === self::VALID_TOKEN;
    }
}
