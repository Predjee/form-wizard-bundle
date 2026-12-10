<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Application\Mail\Admin;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Notification\Application\Mail\Admin\SentMailDetailContributor;
use Yiggle\Hive\Notification\Application\Mail\Port\CustomerMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\SentMailQueryInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;

final class SentMailDetailContributorTest extends TestCase
{
    public function testMailsTheFormHadNobodyToSendToAreNotShownAsSent(): void
    {
        self::assertSame(['mail.payment_failed'], $this->keys(new WizardForm('form'), null));
    }

    public function testMailsThatCouldGoOutAreShownAsSent(): void
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));

        self::assertSame(['mail.admin_notification', 'mail.confirmation', 'mail.payment_failed'], $this->keys($form, 'person@example.test'));
    }

    public function testATurnedOffConfirmationIsNotShownAsSent(): void
    {
        $form = new WizardForm('form');
        $form->setMailSettings($form->getMailSettings()->withDisableCustomerMails(true));

        self::assertSame(['mail.payment_failed'], $this->keys($form, 'person@example.test'));
    }

    /**
     * @return list<string>
     */
    private function keys(WizardForm $form, ?string $customerAddress): array
    {
        $submission = new WizardSubmission('submission');
        $submission->setForm($form);
        $at = new \DateTimeImmutable('2026-12-08 12:00');

        $sentMails = $this->createStub(SentMailQueryInterface::class);
        $sentMails->method('sentFor')->willReturn([
            'admin_notification' => $at,
            'confirmation' => $at,
            'payment_failed' => $at,
        ]);
        $customers = $this->createStub(CustomerMailerInterface::class);
        $customers->method('customerAddress')->willReturn($customerAddress);

        return array_column(new SentMailDetailContributor($sentMails, $customers)->timeline($submission), 0);
    }
}
