<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Application\Mail\Branding;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\Hive\Form\Domain\Mail\MailBranding;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Notification\Application\Mail\Branding\MailBrandingResolver;
use Yiggle\Hive\Notification\Application\Mail\Port\MailLogoUrlResolverInterface;

final class MailBrandingResolverTest extends TestCase
{
    public function testConfigurationIsTheDefault(): void
    {
        $branding = $this->resolver()->resolve(new WizardForm('form'), 'https://example.test', 'en');

        self::assertSame('#123456', $branding->brandColor);
        self::assertSame('https://example.test/logo.png', $branding->logoUrl);
        self::assertSame('Walking club', $branding->footerText);
        self::assertSame(MailTemplateRegistry::DEFAULT_HTML, $branding->htmlTemplate);
        self::assertSame(MailTemplateRegistry::DEFAULT_TEXT, $branding->textTemplate);
    }

    public function testFormOverridesWin(): void
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()->withMailBranding(new MailBranding('#ABCDEF', 7, 'Own footer', 'event')));

        $branding = $this->resolver()->resolve($form, 'https://example.test', 'nl');

        self::assertSame('#abcdef', $branding->brandColor);
        self::assertSame('https://example.test/media/7/nl.png', $branding->logoUrl);
        self::assertSame('Own footer', $branding->footerText);
        self::assertSame('emails/event.html.twig', $branding->htmlTemplate);
        self::assertSame(MailTemplateRegistry::DEFAULT_TEXT, $branding->textTemplate);
    }

    public function testUnsafeOrUnknownValuesFallBack(): void
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()->withMailBranding(new MailBranding('red;background:url(x)', template: 'removed')));

        $branding = $this->resolver()->resolve($form, null, 'en');

        self::assertSame('#123456', $branding->brandColor);
        self::assertNull($branding->logoUrl, 'A relative logo cannot be used without knowing the site.');
        self::assertSame(MailTemplateRegistry::DEFAULT_HTML, $branding->htmlTemplate);
    }

    public function testEmptyBrandingIsNotStored(): void
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()->withMailBranding(new MailBranding(footerText: '  ')));

        self::assertEquals(new MailBranding(), $form->getMailSettings()->getMailBranding());
    }

    private function resolver(): MailBrandingResolver
    {
        $logos = $this->createStub(MailLogoUrlResolverInterface::class);
        $logos->method('resolve')->willReturnCallback(static fn (int $id, string $locale): string => sprintf('/media/%d/%s.png', $id, $locale));

        return new MailBrandingResolver(
            new MailTemplateRegistry([
                'event' => [
                    'label' => 'Event',
                    'html' => 'emails/event.html.twig',
                    'text' => null,
                ],
            ]),
            '#123456',
            '/logo.png',
            'Walking club',
            $logos,
        );
    }
}
