<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Yiggle\Hive\Submission\UserInterface\Twig\ThemeExtension;

final class ThemeExtensionTest extends TestCase
{
    public function testAFormWithoutAReceiptNeedsNoReceiptRoute(): void
    {
        $attributes = new ThemeExtension(new RoutesWithoutTheReceipt())->formAttributes('form');

        self::assertSame('yiggle--hive-bundle--field-validation yiggle--hive-bundle--condition', $attributes['data-controller']);
        self::assertStringNotContainsString('receipt-trigger', $attributes['data-action']);
    }

    public function testAFormWithAReceiptWiresTheLiveReceipt(): void
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/_hive/receipt-preview/form');

        $attributes = new ThemeExtension($urls)->formAttributes('form', [
            'data-controller' => 'analytics',
        ], receipt: true);

        self::assertSame('yiggle--hive-bundle--receipt-trigger yiggle--hive-bundle--field-validation yiggle--hive-bundle--condition analytics', $attributes['data-controller']);
        self::assertSame('/_hive/receipt-preview/form', $attributes['data-yiggle--hive-bundle--receipt-trigger-url-value']);
        self::assertStringContainsString('yiggle--hive-bundle--condition:change->yiggle--hive-bundle--receipt-trigger#update', $attributes['data-action']);
    }
}

/**
 * The website routes of a site with payments switched off: the receipt preview does not exist.
 */
final class RoutesWithoutTheReceipt implements UrlGeneratorInterface
{
    private RequestContext $context;

    public function __construct()
    {
        $this->context = new RequestContext();
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        throw new RouteNotFoundException(\sprintf('Route "%s" does not exist.', $name));
    }

    public function setContext(RequestContext $context): void
    {
        $this->context = $context;
    }

    public function getContext(): RequestContext
    {
        return $this->context;
    }
}
