<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Infrastructure\Mail\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\Hive\Form\Domain\Mail\MailBranding;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailBrandingSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailSenderSection;
use Yiggle\Hive\Tests\Support\Form\SummarySentences;

final class MailSectionSummariesTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string, string, string}>
     */
    public static function senders(): iterable
    {
        yield 'standard' => [null, 'Club', 'Sent from the website’s standard address', 'Verstuurd vanaf het standaardadres van de website'];
        yield 'address only' => ['info@example.com', null, 'Sent from info@example.com', 'Verstuurd vanaf info@example.com'];
        yield 'name and address' => ['info@example.com', 'Club', 'Sent from Club (info@example.com)', 'Verstuurd vanaf Club (info@example.com)'];
    }

    #[DataProvider('senders')]
    public function testSender(?string $email, ?string $name, string $en, string $nl): void
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()->withFromEmail($email)->withFromName($name));

        $this->assertSentences(new MailSenderSection()->summary($form), $en, $nl);
    }

    /**
     * @return iterable<string, array{MailBranding, string, string}>
     */
    public static function brandings(): iterable
    {
        yield 'standard' => [new MailBranding(), 'Standard look', 'Standaardopmaak'];
        yield 'logo and color' => [new MailBranding('#112233', 5), 'With logo · own color', 'Met logo · eigen kleur'];
        yield 'footer and template' => [new MailBranding(footerText: 'Bye', template: 'plain'), 'No logo · standard color · own footer text · own template', 'Zonder logo · standaardkleur · eigen tekst onderaan · eigen template'];
    }

    #[DataProvider('brandings')]
    public function testBranding(MailBranding $branding, string $en, string $nl): void
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()->withMailBranding($branding));

        $this->assertSentences(new MailBrandingSection(new MailTemplateRegistry())->summary($form), $en, $nl);
    }

    private function assertSentences(?SettingsSummary $summary, string $en, string $nl): void
    {
        self::assertSame($en, SummarySentences::render($summary, 'en'));
        self::assertSame($nl, SummarySentences::render($summary, 'nl'));
    }
}
