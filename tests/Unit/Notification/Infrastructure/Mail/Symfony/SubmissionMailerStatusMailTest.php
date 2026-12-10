<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Infrastructure\Mail\Symfony;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Mail\StatusMail;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Payment\Application\Mail\PaymentMailContextProvider;
use Yiggle\Hive\Payment\Application\PaymentRetryUrlGeneratorInterface;
use Yiggle\Hive\Payment\Domain\Mail\StatusMailType;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Support\Notification\BuildsSubmissionMailer;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;

final class SubmissionMailerStatusMailTest extends TestCase
{
    use BuildsSubmissionMailer;

    public function testOwnSubjectAndTextWithPayButtonAndCosts(): void
    {
        [$sent, $result] = $this->send(new StatusMail(true, 'Still open, {{name}}', '<p>Please pay {{totaal}}</p>'));

        self::assertTrue($result);
        self::assertCount(1, $sent);
        self::assertSame('Still open, Ann', $sent[0]->getSubject());
        self::assertSame('ann@example.test', $sent[0]->getTo()[0]->getAddress());
        $context = $sent[0]->getContext();
        self::assertStringStartsWith('<p>Please pay', $context['introText']);
        self::assertStringNotContainsString('Extra', $context['introText']);
        self::assertSame('https://example.test/_wizard/pay/sub?fw_sig=x', $context['paymentUrl']);
        self::assertFalse($context['showData']);
        self::assertNotNull($context['receipt']);
    }

    public function testEmptySettingsUseStandardSubjectAndEscapedText(): void
    {
        [$sent] = $this->send(new StatusMail(true));

        self::assertSame('yiggle_hive.commerce.status_mail.payment_reminder.subject', $sent[0]->getSubject());
        self::assertSame('<p>yiggle_hive.commerce.status_mail.payment_reminder.text</p>', $sent[0]->getContext()['introText']);
    }

    public function testWithoutCustomerAddressNothingIsSent(): void
    {
        [$sent, $result] = $this->send(new StatusMail(true), email: '');

        self::assertFalse($result);
        self::assertSame([], $sent);
    }

    /**
     * @return array{list<TemplatedEmail>, bool}
     */
    private function send(StatusMail $settings, string $email = 'ann@example.test'): array
    {
        $sent = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (RawMessage $message) use (&$sent): void {
            self::assertInstanceOf(TemplatedEmail::class, $message);
            $sent[] = $message;
        });

        $wizard = new Form('form');
        $wizard->rename('Walk');
        $wizard->changeMailSettings($wizard->getMailSettings()->withCustomerEmailToField('email'));
        $wizard->changeMailSettings($wizard->getMailSettings()->withMailTextCustomer('<p>Confirmation</p>'));
        $wizard->changeMailSettings($wizard->getMailSettings()->withCustomerTextBlocks([[
            'text' => '<p>Extra</p>',
        ]]));
        $wizard->changeMailSettings($wizard->getMailSettings()->withStatusMail(StatusMailType::PaymentReminder, $settings));
        $step = new Step('contact');
        $wizard->addStep($step);
        foreach ([
            'name' => 'text',
            'email' => 'email',
        ] as $name => $type) {
            $field = new Field($name . '-field');
            $field->rename($name);
            $field->changeType($type);
            $step->addStepField(new StepField($step, $field));
        }

        $submission = $this->createStub(SubmissionInterface::class);

        $submission->method('answeredForm')->willReturnArgument(0);
        $submission->method('getForm')->willReturn($wizard);
        $submission->method('getData')->willReturn([
            'contact' => [
                'name' => 'Ann',
                'email' => $email,
            ],
        ]);
        $submission->method('getUuid')->willReturn('sub');
        $submission->method('getCurrency')->willReturn('EUR');
        $submission->method('getStatus')->willReturn(SubmissionStatus::AwaitingPayment);

        $calculator = $this->createStub(PriceCalculatorInterface::class);
        $calculator->method('getReceipt')->willReturn(new Receipt([new ReceiptLine('Fee', 1000)], 1000));
        $urls = $this->createStub(PaymentRetryUrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('https://example.test/_wizard/pay/sub?fw_sig=x');

        $notifier = self::submissionMailer($mailer, new FieldValueMapper(), new IdentityTranslator(), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $calculator, contextProviders: [
            new PaymentMailContextProvider(new InMemorySubmissionPayments(), PaymentProfiles::charges(new InMemoryFormPaymentSettings()), new IdentityTranslator(), $urls),
        ]);
        $result = $notifier->sendStatusMail($submission, StatusMailType::PaymentReminder);

        return [$sent, $result];
    }
}
