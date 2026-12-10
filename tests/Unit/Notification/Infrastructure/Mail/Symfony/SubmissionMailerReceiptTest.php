<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Infrastructure\Mail\Symfony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Payment\Application\Mail\PaymentMailContextProvider;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Support\Notification\BuildsSubmissionMailer;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;

final class SubmissionMailerReceiptTest extends TestCase
{
    use BuildsSubmissionMailer;

    #[DataProvider('switches')]
    public function testReceiptFollowsTheMailSwitch(bool $enabled, bool $expectReceipt): void
    {
        $sent = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (RawMessage $message) use (&$sent): void {
            $sent[] = $message;
        });

        $calculator = $this->createStub(PriceCalculatorInterface::class);
        $calculator->method('getReceipt')->willReturn(new Receipt([new ReceiptLine('Fee', 1000)], 1000));

        $wizard = new Form('form');
        $wizard->rename('Registration');
        $paymentSettings = InMemoryFormPaymentSettings::with($wizard, new PaymentSettings(PaymentMode::Online, fixedAmount: '10.00'));
        $wizard->changeMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $wizard->changeMailSettings($wizard->getMailSettings()->withIncludeReceiptInAdminMail($enabled));
        $wizard->changeMailSettings($wizard->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));

        $submission = $this->createStub(SubmissionInterface::class);

        $submission->method('answeredForm')->willReturnArgument(0);
        $submission->method('getData')->willReturn([]);
        $submission->method('getUuid')->willReturn('ref-1');
        $submission->method('getCurrency')->willReturn('EUR');
        $submission->method('getStatus')->willReturn(SubmissionStatus::Completed);
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $payment->transitionTo(PaymentStatus::Completed);

        $charges = PaymentProfiles::charges($paymentSettings);
        $translator = $this->createStub(TranslatorInterface::class);
        self::submissionMailer($mailer, new FieldValueMapper(), $translator, 'noreply@example.test', 'Forms', new ConditionEvaluator(), $calculator, contextProviders: [
            new PaymentMailContextProvider(InMemorySubmissionPayments::with($payment), $charges, $translator),
        ])
            ->sendSubmissionMails($wizard, $submission);

        self::assertCount(1, $sent);
        self::assertInstanceOf(TemplatedEmail::class, $sent[0]);
        $context = $sent[0]->getContext();
        self::assertSame($expectReceipt, $context['receipt'] !== null);
        self::assertSame('ref-1', $context['reference']);
        self::assertSame('completed', $context['paymentStatus']);
    }

    public function testSubjectAndTextUseVariables(): void
    {
        $sent = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (RawMessage $message) use (&$sent): void {
            $sent[] = $message;
        });

        $wizard = new Form('form');
        $wizard->rename('Registration');
        $wizard->changeMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $wizard->changeMailSettings($wizard->getMailSettings()->withSubject('Thanks {{first_name}} ({{referentie}})'));
        $wizard->changeMailSettings($wizard->getMailSettings()->withMailTextAdmin('<p>Hello {{first_name}}, {{nickname|friend}}</p>'));
        $wizard->changeMailSettings($wizard->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));
        $step = new Step('contact');
        $wizard->addStep($step);
        $field = new Field('first-name');
        $field->rename('first_name');
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field));

        $submission = $this->createStub(SubmissionInterface::class);

        $submission->method('answeredForm')->willReturnArgument(0);
        $submission->method('getData')->willReturn([
            'contact' => [
                'first_name' => '<b>Ann</b>',
            ],
        ]);
        $submission->method('getUuid')->willReturn('ref-1');
        $submission->method('getCurrency')->willReturn('EUR');
        $submission->method('getCreatedAt')->willReturn(new \DateTimeImmutable('2026-10-30'));

        $calculator = $this->createStub(PriceCalculatorInterface::class);
        $calculator->method('getReceipt')->willReturn(new Receipt([], 0));

        self::submissionMailer($mailer, new FieldValueMapper(), $this->createStub(TranslatorInterface::class), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $calculator)
            ->sendSubmissionMails($wizard, $submission);

        self::assertInstanceOf(TemplatedEmail::class, $sent[0]);
        self::assertSame('Thanks <b>Ann</b> (ref-1)', $sent[0]->getSubject());
        self::assertSame('<p>Hello &lt;b&gt;Ann&lt;/b&gt;, friend</p>', $sent[0]->getContext()['introText']);
    }

    #[DataProvider('customerSubjects')]
    public function testMailsHaveTheirOwnSubjectAndAdminMailRepliesToTheCustomer(?string $customerSubject, string $expected): void
    {
        $sent = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (RawMessage $message) use (&$sent): void {
            $sent[] = $message;
        });

        $wizard = new Form('form');
        $wizard->rename('Registration');
        $wizard->changeMailSettings($wizard->getMailSettings()->withSubject('New registration'));
        $wizard->changeMailSettings($wizard->getMailSettings()->withCustomerSubject($customerSubject));
        $wizard->changeMailSettings($wizard->getMailSettings()->withCustomerEmailToField('email'));
        $wizard->changeMailSettings($wizard->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));
        $step = new Step('contact');
        $wizard->addStep($step);
        $field = new Field('email-field');
        $field->rename('email');
        $field->changeType('email');
        $step->addStepField(new StepField($step, $field));

        $submission = $this->createStub(SubmissionInterface::class);

        $submission->method('answeredForm')->willReturnArgument(0);
        $submission->method('getData')->willReturn([
            'contact' => [
                'email' => 'ann@example.test',
            ],
        ]);
        $submission->method('getCurrency')->willReturn('EUR');

        $calculator = $this->createStub(PriceCalculatorInterface::class);
        $calculator->method('getReceipt')->willReturn(new Receipt([], 0));

        self::submissionMailer($mailer, new FieldValueMapper(), $this->createStub(TranslatorInterface::class), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $calculator)
            ->sendSubmissionMails($wizard, $submission);

        self::assertCount(2, $sent);
        [$admin, $customer] = $sent;
        self::assertInstanceOf(TemplatedEmail::class, $admin);
        self::assertInstanceOf(TemplatedEmail::class, $customer);
        self::assertSame('New registration', $admin->getSubject());
        self::assertSame('ann@example.test', $admin->getReplyTo()[0]->getAddress());
        self::assertTrue($admin->getContext()['showData']);
        self::assertSame($expected, $customer->getSubject());
        self::assertSame([], $customer->getReplyTo());
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function customerSubjects(): iterable
    {
        yield 'own subject' => ['Thanks for registering', 'Thanks for registering'];
        yield 'falls back to the shared subject' => [null, 'New registration'];
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function switches(): iterable
    {
        yield 'enabled' => [true, true];
        yield 'disabled' => [false, false];
    }
}
