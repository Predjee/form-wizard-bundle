<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Yiggle\FormWizardBundle\Form\Application\Admin\AdminConditionParser;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\FormWizardBundle\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\AdminMailSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\CustomerMailSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\MailBrandingSection;

final class MailSectionsTest extends TestCase
{
    public function testANewFormSendsBothMails(): void
    {
        $wizard = new WizardForm('wizard');

        self::assertTrue($this->adminMail()->read($wizard)['sendAdminMails']);
        self::assertTrue($this->customerMail()->read($wizard)['sendCustomerMails']);
    }

    #[DataProvider('mailSwitches')]
    public function testMailSwitchesAreTheInverseOfTheStoredDisableFlags(bool $stored, ?bool $disable, ?bool $send, bool $expectedDisabled): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails($stored)->withDisableCustomerMails($stored));

        $this->adminMail()->write($wizard, [
            'disableAdminMails' => $disable,
            'sendAdminMails' => $send,
        ]);
        $this->customerMail()->write($wizard, [
            'disableCustomerMails' => $disable,
            'sendCustomerMails' => $send,
        ]);

        self::assertSame($expectedDisabled, $wizard->getMailSettings()->isDisableAdminMails());
        self::assertSame($expectedDisabled, $wizard->getMailSettings()->isDisableCustomerMails());
        self::assertSame(! $expectedDisabled, $this->adminMail()->read($wizard)['sendAdminMails']);
        self::assertSame(! $expectedDisabled, $this->customerMail()->read($wizard)['sendCustomerMails']);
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
        $wizard = new WizardForm('wizard');

        $this->adminMail()->write($wizard, [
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
        ]], $this->adminMail()->read($wizard)['receivers']);
    }

    #[DataProvider('invalidEmails')]
    public function testAReceiverNeedsAValidEmailAddress(string $email): void
    {
        try {
            $this->adminMail()->write(new WizardForm('wizard'), [
                'receivers' => [[
                    'email' => $email,
                ]],
            ]);
            self::fail('A receiver without a valid email address must be rejected.');
        } catch (InvalidWizardDefinition $exception) {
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
        $wizard = new WizardForm('wizard');

        $this->customerMail()->write($wizard, [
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
        ]], $wizard->getMailSettings()->getCustomerTextBlocks());
    }

    public function testMissingTextsKeepWhatIsStoredAndNullClearsThem(): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setMailSettings($wizard->getMailSettings()->withSubject('Stored')->withCustomerSubject('Stored'));

        $this->adminMail()->write($wizard, []);
        $this->customerMail()->write($wizard, [
            'customerSubject' => null,
        ]);

        self::assertSame('Stored', $wizard->getMailSettings()->getSubject());
        self::assertNull($wizard->getMailSettings()->getCustomerSubject());
    }

    public function testATemplateThatIsNotRegisteredFallsBackToTheDefault(): void
    {
        $wizard = new WizardForm('wizard');
        $section = new MailBrandingSection(new MailTemplateRegistry());

        $section->write($wizard, [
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
        ], $section->read($wizard));
    }

    private function adminMail(): AdminMailSection
    {
        return new AdminMailSection(
            $this->conditionFieldTypes(),
            new CommerceFeature(false),
            new AdminConditionParser(),
            Validation::createValidator(),
        );
    }

    private function customerMail(): CustomerMailSection
    {
        return new CustomerMailSection($this->conditionFieldTypes(), new CommerceFeature(false), new AdminConditionParser());
    }

    private function conditionFieldTypes(): ConditionFieldTypes
    {
        return new ConditionFieldTypes($this->createStub(WizardFieldTypeRegistryInterface::class));
    }
}
