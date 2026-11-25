<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Infrastructure\Symfony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailContextProvider;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;
use Yiggle\FormWizardBundle\Tests\Support\Mail\BuildsSubmissionMailer;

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
        $calculator->method('getReceipt')->willReturn(new WizardReceipt([new ReceiptLine('Fee', 1000)], 1000));

        $wizard = new WizardForm('form');
        $wizard->setTitle('Registration');
        $paymentSettings = InMemoryFormPaymentSettings::with($wizard, new PaymentSettings(PaymentMode::Required));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $wizard->setMailSettings($wizard->getMailSettings()->withIncludeReceiptInAdminMail($enabled));
        $wizard->setMailSettings($wizard->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([]);
        $submission->method('getUuid')->willReturn('ref-1');
        $submission->method('getCurrency')->willReturn('EUR');
        $submission->method('getStatus')->willReturn(SubmissionStatus::Completed);
        $payment = new SubmissionPayment($submission, 1000, 'EUR', 'test');
        $payment->transitionTo(PaymentStatus::Completed);

        $commerce = new CommerceFeature(true, new FormPaymentProfile($paymentSettings));
        $translator = $this->createStub(TranslatorInterface::class);
        self::submissionMailer($mailer, new FieldValueMapper(), $translator, 'noreply@example.test', 'Forms', new ConditionEvaluator(), $calculator, commerce: $commerce, contextProviders: [
            new PaymentMailContextProvider(InMemorySubmissionPayments::with($payment), $commerce, $translator),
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

        $wizard = new WizardForm('form');
        $wizard->setTitle('Registration');
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $wizard->setMailSettings($wizard->getMailSettings()->withSubject('Thanks {{first_name}} ({{referentie}})'));
        $wizard->setMailSettings($wizard->getMailSettings()->withMailTextAdmin('<p>Hello {{first_name}}, {{nickname|friend}}</p>'));
        $wizard->setMailSettings($wizard->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        $field = new WizardField('first-name');
        $field->setName('first_name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field));

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([
            'contact' => [
                'first_name' => '<b>Ann</b>',
            ],
        ]);
        $submission->method('getUuid')->willReturn('ref-1');
        $submission->method('getCurrency')->willReturn('EUR');
        $submission->method('getCreatedAt')->willReturn(new \DateTimeImmutable('2026-10-30'));

        $calculator = $this->createStub(PriceCalculatorInterface::class);
        $calculator->method('getReceipt')->willReturn(new WizardReceipt([], 0));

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

        $wizard = new WizardForm('form');
        $wizard->setTitle('Registration');
        $wizard->setMailSettings($wizard->getMailSettings()->withSubject('New registration'));
        $wizard->setMailSettings($wizard->getMailSettings()->withCustomerSubject($customerSubject));
        $wizard->setMailSettings($wizard->getMailSettings()->withCustomerEmailToField('email'));
        $wizard->setMailSettings($wizard->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        $field = new WizardField('email-field');
        $field->setName('email');
        $field->setType('email');
        $step->addStepField(new WizardStepField($step, $field));

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([
            'contact' => [
                'email' => 'ann@example.test',
            ],
        ]);
        $submission->method('getCurrency')->willReturn('EUR');

        $calculator = $this->createStub(PriceCalculatorInterface::class);
        $calculator->method('getReceipt')->willReturn(new WizardReceipt([], 0));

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
