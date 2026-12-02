<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardRenderVariant;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAdvancedSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\FormWizardBundle\Tests\Support\Form\SummarySentences;

final class FormSectionSummariesTest extends TestCase
{
    /**
     * @return iterable<string, array{?int, ?int, bool, string, string}>
     */
    public static function privacyStates(): iterable
    {
        yield 'own period, captcha on' => [12, null, true, 'Answers kept 12 months · captcha on', 'Antwoorden blijven 12 maanden bewaard · captcha aan'];
        yield 'one month' => [1, null, false, 'Answers kept 1 month · no captcha', 'Antwoorden blijven 1 maand bewaard · geen captcha'];
        yield 'site default period' => [null, 24, false, 'Answers kept 24 months · no captcha', 'Antwoorden blijven 24 maanden bewaard · geen captcha'];
        yield 'site default without a period' => [null, null, false, 'Answers kept forever · no captcha', 'Antwoorden blijven altijd bewaard · geen captcha'];
        yield 'forever' => [0, 24, true, 'Answers kept forever · captcha on', 'Antwoorden blijven altijd bewaard · captcha aan'];
    }

    #[DataProvider('privacyStates')]
    public function testPrivacy(?int $months, ?int $siteMonths, bool $captcha, string $en, string $nl): void
    {
        $form = new WizardForm('form')->setRetentionMonths($months)->setCaptchaEnabled($captcha);

        $this->assertSentences(new FormPrivacySection($siteMonths)->summary($form), $en, $nl);
    }

    /**
     * @return iterable<string, array{?array<string, mixed>, bool, string, string}>
     */
    public static function afterSendingStates(): iterable
    {
        yield 'message' => [null, false, 'Shows a thank-you message', 'Toont een bedankbericht'];
        yield 'empty link, overview' => [[
            'href' => '',
        ], true, 'Shows a thank-you message · overview of the answers before sending', 'Toont een bedankbericht · overzicht van de antwoorden voor het versturen'];
        yield 'redirect' => [[
            'href' => '/thanks',
        ], false, 'Visitors go on to another page', 'Bezoekers gaan door naar een andere pagina'];
    }

    /**
     * @param array<string, mixed>|null $link
     */
    #[DataProvider('afterSendingStates')]
    public function testAfterSending(?array $link, bool $overview, string $en, string $nl): void
    {
        $form = new WizardForm('form')->setShowSummary($overview);
        $form->setCompletionMessages($form->getCompletionMessages()->withSuccessLink($link));

        $this->assertSentences(new FormAfterSendingSection()->summary($form), $en, $nl);
    }

    /**
     * @return iterable<string, array{WizardRenderVariant, ?string, string, string}>
     */
    public static function advancedStates(): iterable
    {
        yield 'defaults' => [WizardRenderVariant::Card, null, 'Shown as a card · standard button text', 'Getoond als kaart · standaard knoptekst'];
        yield 'blank label' => [WizardRenderVariant::Card, '  ', 'Shown as a card · standard button text', 'Getoond als kaart · standaard knoptekst'];
        yield 'inline, own label' => [WizardRenderVariant::Inline, 'Sign up', 'Shown within the page · button says “Sign up”', 'Getoond in de pagina · knop zegt “Sign up”'];
    }

    #[DataProvider('advancedStates')]
    public function testAdvanced(WizardRenderVariant $variant, ?string $label, string $en, string $nl): void
    {
        $form = new WizardForm('form');
        $form->setRenderVariant($variant);
        $form->setCompletionMessages($form->getCompletionMessages()->withSubmitLabel($label));

        $this->assertSentences(new FormAdvancedSection()->summary($form), $en, $nl);
    }

    private function assertSentences(?SettingsSummary $summary, string $en, string $nl): void
    {
        self::assertSame($en, SummarySentences::render($summary, 'en'));
        self::assertSame($nl, SummarySentences::render($summary, 'nl'));
    }
}
