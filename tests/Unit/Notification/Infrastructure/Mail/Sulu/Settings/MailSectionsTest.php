<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Infrastructure\Mail\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;
use Yiggle\Hive\Form\Application\Admin\AdminConditionParser;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsField;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Notification\Application\Mail\Template\MailVariableBuilder;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\AdminMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\CustomerMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailBrandingSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailFormFacts;
use Yiggle\Hive\Payment\Application\Mail\PaymentMailContextProvider;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;
use Yiggle\Hive\Tests\Support\Submission\FieldValueMappers;

final class MailSectionsTest extends TestCase
{
    public function testANewFormSendsBothMails(): void
    {
        $form = new Form('wizard');

        self::assertTrue($this->adminMail()->read($form)['sendAdminMails']);
        self::assertTrue($this->customerMail()->read($form)['sendCustomerMails']);
    }

    #[DataProvider('mailSwitches')]
    public function testMailSwitchesAreTheInverseOfTheStoredDisableFlags(bool $stored, ?bool $disable, ?bool $send, bool $expectedDisabled): void
    {
        $form = new Form('wizard');
        $form->changeMailSettings($form->getMailSettings()->withDisableAdminMails($stored)->withDisableCustomerMails($stored));

        $this->adminMail()->write($form, [
            'disableAdminMails' => $disable,
            'sendAdminMails' => $send,
        ]);
        $this->customerMail()->write($form, [
            'disableCustomerMails' => $disable,
            'sendCustomerMails' => $send,
        ]);

        self::assertSame($expectedDisabled, $form->getMailSettings()->isDisableAdminMails());
        self::assertSame($expectedDisabled, $form->getMailSettings()->isDisableCustomerMails());
        self::assertSame(! $expectedDisabled, $this->adminMail()->read($form)['sendAdminMails']);
        self::assertSame(! $expectedDisabled, $this->customerMail()->read($form)['sendCustomerMails']);
    }

    /**
     * @return iterable<string, array{bool, ?bool, ?bool, bool}>
     */
    public static function mailSwitches(): iterable
    {
        yield 'nothing sent keeps sending' => [false, null, null, false];
        yield 'nothing sent keeps disabled' => [true, null, null, true];
        yield 'old disable key still works' => [false, true, null, true];
        yield 'switch on enables' => [true, null, true, false];
        yield 'switch off disables' => [false, null, false, true];
        yield 'switch wins over a stale disable key' => [true, true, true, false];
        yield 'switch off wins over a stale enable key' => [false, false, false, true];
    }

    public function testReceiversAreStoredAndReadBack(): void
    {
        $form = new Form('wizard');

        $this->adminMail()->write($form, [
            'receivers' => [[
                'type' => 'receiver',
                'receiverType' => 'cc',
                'email' => 'office@example.com',
                'name' => 'Office',
            ]],
        ]);

        self::assertSame([[
            'type' => 'receiver',
            'email' => 'office@example.com',
            'name' => 'Office',
            'receiverType' => 'cc',
            'conditions' => null,
        ]], $this->adminMail()->read($form)['receivers']);
    }

    #[DataProvider('invalidEmails')]
    public function testAReceiverNeedsAValidEmailAddress(string $email): void
    {
        try {
            $this->adminMail()->write(new Form('wizard'), [
                'receivers' => [[
                    'email' => $email,
                ]],
            ]);
            self::fail('A receiver without a valid email address must be rejected.');
        } catch (InvalidFormDefinition $exception) {
            self::assertSame('receivers', $exception->property);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEmails(): iterable
    {
        yield 'empty' => [''];
        yield 'not an address' => ['not-an-email'];
    }

    public function testEmptyTextBlocksAreDropped(): void
    {
        $form = new Form('wizard');

        $this->customerMail()->write($form, [
            'customerTextBlocks' => [[
                'type' => 'text_block',
                'text' => '<p> </p>',
            ], [
                'type' => 'text_block',
                'text' => '<p>Route</p>',
            ]],
        ]);

        self::assertSame([[
            'text' => '<p>Route</p>',
        ]], $form->getMailSettings()->getCustomerTextBlocks());
    }

    public function testMissingTextsKeepWhatIsStoredAndNullClearsThem(): void
    {
        $form = new Form('wizard');
        $form->changeMailSettings($form->getMailSettings()->withSubject('Stored')->withCustomerSubject('Stored'));

        $this->adminMail()->write($form, []);
        $this->customerMail()->write($form, [
            'customerSubject' => null,
        ]);

        self::assertSame('Stored', $form->getMailSettings()->getSubject());
        self::assertNull($form->getMailSettings()->getCustomerSubject());
    }

    public function testATemplateThatIsNotRegisteredFallsBackToTheDefault(): void
    {
        $form = new Form('wizard');
        $section = new MailBrandingSection(new MailTemplateRegistry());

        $section->write($form, [
            'mailBrandColor' => '#ff0000',
            'mailLogo' => [
                'id' => 7,
            ],
            'mailTemplate' => 'gone',
        ]);

        self::assertSame([
            'mailBrandColor' => '#ff0000',
            'mailLogo' => [
                'id' => 7,
            ],
            'mailFooterText' => null,
            'mailTemplate' => null,
        ], $section->read($form));
    }

    public function testTheReceiptSwitchesShowOnlyForAFormThatCostsMoney(): void
    {
        $profile = PaymentProfiles::of(new InMemoryFormPaymentSettings());

        self::assertSame(MailFormFacts::RECEIPT_APPLIES, $this->built($this->adminMail($profile), 'includeReceiptInAdminMail')?->visibleCondition());
        self::assertSame(MailFormFacts::RECEIPT_APPLIES, $this->built($this->customerMail($profile), 'includeReceiptInCustomerMail')?->visibleCondition());
    }

    public function testWithoutMoneyNoReceiptSwitchIsShown(): void
    {
        self::assertNull($this->built($this->adminMail(), 'includeReceiptInAdminMail'));
        self::assertNull($this->built($this->customerMail(), 'includeReceiptInCustomerMail'));
    }

    /**
     * @param list<string> $variables
     */
    #[DataProvider('paymentSetups')]
    public function testTheFormTellsWhetherItCostsMoneyAndWhichVariablesItsMailsOffer(PaymentSettings $paymentSettings, bool $costsMoney, array $variables): void
    {
        $form = new Form('wizard');
        $form->changeMailSettings($form->getMailSettings()->withIncludeReceiptInAdminMail(true));
        $settings = InMemoryFormPaymentSettings::with($form, $paymentSettings);
        $mailVariables = new MailVariableBuilder(FieldValueMappers::core(), new IdentityTranslator(), [
            new PaymentMailContextProvider(new InMemorySubmissionPayments(), PaymentProfiles::charges($settings), new IdentityTranslator()),
        ]);

        $read = $this->adminMail(PaymentProfiles::of($settings), $mailVariables)->read($form);

        self::assertSame($costsMoney, $read[MailFormFacts::COSTS_MONEY]);
        self::assertSame($variables, $read[MailFormFacts::VARIABLES]);
        self::assertTrue($read['includeReceiptInAdminMail'], 'A hidden switch keeps its stored value.');
    }

    /**
     * @return iterable<string, array{PaymentSettings, bool, list<string>}>
     */
    public static function paymentSetups(): iterable
    {
        yield 'free form' => [new PaymentSettings(PaymentMode::Online), false, ['reference', 'date', 'form']];
        yield 'paid offline' => [new PaymentSettings(PaymentMode::Offline, fixedAmount: '10.00'), true, ['reference', 'date', 'form']];
        yield 'paid online' => [new PaymentSettings(PaymentMode::Online, fixedAmount: '10.00'), true, ['reference', 'date', 'payment_status', 'form']];
    }

    private function adminMail(FormPaymentProfileInterface $payments = new NoPaymentProfile(), ?MailVariableBuilder $variables = null): AdminMailSection
    {
        return new AdminMailSection(
            $this->conditionFieldTypes(),
            $payments,
            new AdminConditionParser(),
            Validation::createValidator(),
            $variables ?? new MailVariableBuilder(FieldValueMappers::core(), new IdentityTranslator()),
        );
    }

    private function customerMail(FormPaymentProfileInterface $payments = new NoPaymentProfile()): CustomerMailSection
    {
        return new CustomerMailSection($this->conditionFieldTypes(), $payments, new AdminConditionParser());
    }

    private function built(AdminMailSection|CustomerMailSection $mail, string $name): ?SettingsField
    {
        $section = new SettingsSectionBuilder($mail::key());
        $mail->build($section);

        return array_find($section->fields(), static fn (SettingsField $field): bool => $field->name() === $name);
    }

    private function conditionFieldTypes(): ConditionFieldTypes
    {
        return new ConditionFieldTypes($this->createStub(FieldTypeRegistryInterface::class));
    }
}
