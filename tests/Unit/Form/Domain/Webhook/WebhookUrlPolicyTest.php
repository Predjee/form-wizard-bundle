<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Domain\Webhook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Webhook\WebhookUrlPolicy;

final class WebhookUrlPolicyTest extends TestCase
{
    #[DataProvider('urls')]
    public function testOnlyPublicHttpsAddressesAreAllowed(string $url, bool $allowed): void
    {
        self::assertSame($allowed, WebhookUrlPolicy::isAllowed($url));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function urls(): iterable
    {
        yield 'public https host' => ['https://hooks.example.com/form?x=1', true];
        yield 'uppercase scheme' => ['HTTPS://hooks.example.com', true];
        yield 'public ipv4' => ['https://93.184.215.14/hook', true];
        yield 'public ipv6' => ['https://[2606:4700:4700::1111]/hook', true];
        yield 'plain http' => ['http://hooks.example.com', false];
        yield 'other scheme' => ['ftp://hooks.example.com', false];
        yield 'not a url' => ['hooks.example.com', false];
        yield 'credentials' => ['https://user:pass@hooks.example.com', false];
        yield 'localhost' => ['https://localhost/hook', false];
        yield 'localhost subdomain' => ['https://app.localhost', false];
        yield 'local domain' => ['https://printer.local', false];
        yield 'internal domain' => ['https://api.internal', false];
        yield 'single label host' => ['https://intranet', false];
        yield 'loopback ipv4' => ['https://127.0.0.1', false];
        yield 'private ipv4' => ['https://10.0.0.5', false];
        yield 'private ipv4 192' => ['https://192.168.1.10', false];
        yield 'link local metadata' => ['https://169.254.169.254/latest', false];
        yield 'loopback ipv6' => ['https://[::1]/hook', false];
        yield 'unique local ipv6' => ['https://[fd00::1]/hook', false];
    }
}
