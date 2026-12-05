<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Application\Type;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailTypes;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\MailSettings;
use Yiggle\FormWizardBundle\Mail\Application\Type\LifecycleMailTypeRegistry;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;

#[CoversClass(LifecycleMailTypeRegistry::class)]
#[CoversClass(PaymentMailTypes::class)]
final class LifecycleMailTypeRegistryTest extends TestCase
{
    public function testCommerceRegistersThePaymentMails(): void
    {
        $registry = new LifecycleMailTypeRegistry([new PaymentMailTypes(new InMemorySubmissionPayments())]);

        self::assertSame(['payment_failed', 'payment_reminder', 'payment_refunded'], array_keys($registry->all()));
        self::assertSame(StatusMailType::PaymentReminder, $registry->get('payment_reminder'));
        self::assertTrue(StatusMailType::PaymentReminder->isDelayed());
        self::assertFalse(StatusMailType::PaymentFailed->isDelayed());
        self::assertNull($registry->get('unknown'));
    }

    public function testWithoutProvidersThereAreNoLifecycleMails(): void
    {
        self::assertSame([], new LifecycleMailTypeRegistry()->all());
    }

    public function testDuplicateKeysAreRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"payment_failed" is registered twice');

        new LifecycleMailTypeRegistry([new PaymentMailTypes(new InMemorySubmissionPayments()), new PaymentMailTypes(new InMemorySubmissionPayments())])->all();
    }

    public function testStoredStatusMailsAreReadThroughTheRegisteredType(): void
    {
        $stored = new MailSettings()->withStatusMail(StatusMailType::PaymentReminder, new StatusMail(true, 'Reminder', null, 48));
        $type = new LifecycleMailTypeRegistry([new PaymentMailTypes(new InMemorySubmissionPayments())])->get('payment_reminder');
        self::assertNotNull($type);

        $mail = $stored->getStatusMail($type);

        self::assertTrue($mail->enabled);
        self::assertSame('Reminder', $mail->subject);
        self::assertSame(48, $mail->afterHours);
    }
}
