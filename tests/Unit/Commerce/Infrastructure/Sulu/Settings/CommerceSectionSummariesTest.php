<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Support\Form\SummarySentences;

final class CommerceSectionSummariesTest extends TestCase
{
    /**
     * @return iterable<string, array{list<?string>, string, string}>
     */
    public static function paymentTexts(): iterable
    {
        yield 'standard' => [[null, ' ', null, null], 'Standard texts', 'Standaardteksten'];
        yield 'one' => [['Wait', null, null, null], '1 text changed', '1 tekst aangepast'];
        yield 'all' => [['Wait', 'Please wait', 'Failed', 'It failed'], '4 texts changed', '4 teksten aangepast'];
    }

    /**
     * @param list<?string> $texts
     */
    #[DataProvider('paymentTexts')]
    public function testPaymentTexts(array $texts, string $en, string $nl): void
    {
        $form = new WizardForm('form');
        $form->setCompletionMessages($form->getCompletionMessages()
            ->withPaymentPendingTitle($texts[0])
            ->withPaymentPendingText($texts[1])
            ->withPaymentFailedTitle($texts[2])
            ->withPaymentFailedText($texts[3]));

        $this->assertSentences(new PaymentTextsSection()->summary($form), $en, $nl);
    }

    /**
     * @return iterable<string, array{bool, string, string}>
     */
    public static function discountCodes(): iterable
    {
        yield 'on' => [true, 'Visitors can use a discount code', 'Bezoekers kunnen een kortingscode gebruiken'];
        yield 'off' => [false, 'No discount codes', 'Geen kortingscodes'];
    }

    #[DataProvider('discountCodes')]
    public function testDiscountCodes(bool $enabled, string $en, string $nl): void
    {
        $form = new WizardForm('form');
        $settings = InMemoryFormPaymentSettings::with($form, new PaymentSettings(discountCodesEnabled: $enabled));

        $this->assertSentences(new DiscountCodesSection($settings)->summary($form), $en, $nl);
    }

    /**
     * @return iterable<string, array{0: bool, 1: bool, 2: int, 3: string, 4: string, 5?: bool}>
     */
    public static function paymentMails(): iterable
    {
        yield 'none' => [false, false, 24, 'No mail when a payment fails · no reminder', 'Geen mail als een betaling mislukt · geen herinnering'];
        yield 'both' => [true, true, 48, 'Mail when a payment fails · reminder after 48 hours', 'Mail als een betaling mislukt · herinnering na 48 uur'];
        yield 'one hour' => [false, true, 1, 'No mail when a payment fails · reminder after 1 hour', 'Geen mail als een betaling mislukt · herinnering na 1 uur'];
        yield 'refund' => [false, false, 24, 'No mail when a payment fails · no reminder · mail when money is refunded', 'Geen mail als een betaling mislukt · geen herinnering · mail bij een terugbetaling', true];
    }

    #[DataProvider('paymentMails')]
    public function testPaymentMails(bool $failed, bool $reminder, int $hours, string $en, string $nl, bool $refunded = false): void
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()
            ->withStatusMail(StatusMailType::PaymentFailed, new StatusMail($failed))
            ->withStatusMail(StatusMailType::PaymentReminder, new StatusMail($reminder, afterHours: $hours))
            ->withStatusMail(StatusMailType::PaymentRefunded, new StatusMail($refunded)));

        $this->assertSentences(new PaymentMailsSection()->summary($form), $en, $nl);
    }

    private function assertSentences(?SettingsSummary $summary, string $en, string $nl): void
    {
        self::assertSame($en, SummarySentences::render($summary, 'en'));
        self::assertSame($nl, SummarySentences::render($summary, 'nl'));
    }
}
