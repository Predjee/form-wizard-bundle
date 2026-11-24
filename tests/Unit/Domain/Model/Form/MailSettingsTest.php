<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Domain\Model\Form;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Notification\MailBranding;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\MailSettings;

final class MailSettingsTest extends TestCase
{
    public function testDefaultsSendBothMailsWithAFormCopyForTheAdminOnly(): void
    {
        $settings = new MailSettings();

        self::assertFalse($settings->isDisableAdminMails());
        self::assertFalse($settings->isDisableCustomerMails());
        self::assertTrue($settings->isIncludeFormCopyInAdminMail());
        self::assertFalse($settings->isIncludeFormCopyInCustomerMail());
        self::assertFalse($settings->isIncludeReceiptInAdminMail());
        self::assertFalse($settings->isIncludeReceiptInCustomerMail());
        self::assertSame([], $settings->getReceivers());
        self::assertSame([], $settings->getCustomerTextBlocks());
        self::assertNull($settings->getSubject());
        self::assertNull($settings->getFromEmail());
        self::assertEquals(new MailBranding(), $settings->getMailBranding());
        self::assertFalse($settings->getStatusMail(StatusMailType::PaymentReminder)->enabled);
    }

    public function testWithersReturnANewInstanceAndLeaveTheOriginalUntouched(): void
    {
        $original = new MailSettings();
        $receivers = [[
            'type' => 'to',
            'email' => 'office@example.test',
        ]];
        $blocks = [[
            'text' => '<p>Bring water</p>',
        ]];

        $changed = $original
            ->withSubject('New registration')
            ->withCustomerSubject('Thanks')
            ->withFromName('Office')
            ->withMailTextAdmin('<p>Admin</p>')
            ->withMailTextCustomer('<p>Customer</p>')
            ->withCustomerEmailToField('email')
            ->withReceivers($receivers)
            ->withCustomerTextBlocks($blocks)
            ->withDisableAdminMails(true)
            ->withDisableCustomerMails(true)
            ->withIncludeFormCopyInAdminMail(false)
            ->withIncludeFormCopyInCustomerMail(true)
            ->withIncludeReceiptInAdminMail(true)
            ->withIncludeReceiptInCustomerMail(true);

        self::assertNotSame($original, $changed);
        self::assertEquals(new MailSettings(), $original);
        self::assertSame('New registration', $changed->getSubject());
        self::assertSame('Thanks', $changed->getCustomerSubject());
        self::assertSame('Office', $changed->getFromName());
        self::assertSame('<p>Admin</p>', $changed->getMailTextAdmin());
        self::assertSame('<p>Customer</p>', $changed->getMailTextCustomer());
        self::assertSame('email', $changed->getCustomerEmailToField());
        self::assertSame($receivers, $changed->getReceivers());
        self::assertSame($blocks, $changed->getCustomerTextBlocks());
        self::assertTrue($changed->isDisableAdminMails());
        self::assertTrue($changed->isDisableCustomerMails());
        self::assertFalse($changed->isIncludeFormCopyInAdminMail());
        self::assertTrue($changed->isIncludeFormCopyInCustomerMail());
        self::assertTrue($changed->isIncludeReceiptInAdminMail());
        self::assertTrue($changed->isIncludeReceiptInCustomerMail());
    }

    public function testFromEmailIsTrimmedAndLowerCased(): void
    {
        self::assertSame('office@example.test', new MailSettings()->withFromEmail('  Office@Example.TEST ')->getFromEmail());
        self::assertNull(new MailSettings()->withFromEmail('x@example.test')->withFromEmail(null)->getFromEmail());
    }

    public function testStatusMailsAreStoredPerTypeWithoutTouchingTheOthers(): void
    {
        $reminder = new StatusMail(true, 'Reminder', '<p>Pay</p>', 48);
        $failed = new StatusMail(true, 'Failed');

        $settings = new MailSettings()
            ->withStatusMail(StatusMailType::PaymentReminder, $reminder)
            ->withStatusMail(StatusMailType::PaymentFailed, $failed);

        self::assertEquals($reminder, $settings->getStatusMail(StatusMailType::PaymentReminder));
        self::assertEquals($failed, $settings->getStatusMail(StatusMailType::PaymentFailed));
    }

    public function testBrandingRoundTripsAndAnEmptyBrandingResetsToDefaults(): void
    {
        $branding = new MailBranding('#ff6600', 7, 'Footer');

        $settings = new MailSettings()->withMailBranding($branding);
        self::assertEquals($branding, $settings->getMailBranding());

        self::assertEquals(new MailBranding(), $settings->withMailBranding(new MailBranding())->getMailBranding());
    }

    public function testEmptyTextBlocksAreStoredAsNone(): void
    {
        $settings = new MailSettings()
            ->withCustomerTextBlocks([[
                'text' => 'x',
            ]])
            ->withCustomerTextBlocks([]);

        self::assertSame([], $settings->getCustomerTextBlocks());
        self::assertEquals(new MailSettings(), $settings);
    }
}
