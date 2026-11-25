<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Infrastructure\Symfony;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailContextProvider;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Mail\StatusMailType;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Mail\StatusMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\ReceiptLine;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemorySubmissionPayments;
use Yiggle\FormWizardBundle\Tests\Support\Mail\BuildsSubmissionMailer;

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

        self::assertSame('yiggle_form_wizard.commerce.status_mail.payment_reminder.subject', $sent[0]->getSubject());
        self::assertSame('<p>yiggle_form_wizard.commerce.status_mail.payment_reminder.text</p>', $sent[0]->getContext()['introText']);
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

        $wizard = new WizardForm('form');
        $wizard->setTitle('Walk');
        $wizard->setMailSettings($wizard->getMailSettings()->withCustomerEmailToField('email'));
        $wizard->setMailSettings($wizard->getMailSettings()->withMailTextCustomer('<p>Confirmation</p>'));
        $wizard->setMailSettings($wizard->getMailSettings()->withCustomerTextBlocks([[
            'text' => '<p>Extra</p>',
        ]]));
        $wizard->setMailSettings($wizard->getMailSettings()->withStatusMail(StatusMailType::PaymentReminder, $settings));
        $step = new WizardStep('contact');
        $wizard->addStep($step);
        foreach ([
            'name' => 'text',
            'email' => 'email',
        ] as $name => $type) {
            $field = new WizardField($name . '-field');
            $field->setName($name);
            $field->setType($type);
            $step->addStepField(new WizardStepField($step, $field));
        }

        $submission = $this->createStub(WizardSubmissionInterface::class);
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
        $calculator->method('getReceipt')->willReturn(new WizardReceipt([new ReceiptLine('Fee', 1000)], 1000));
        $urls = $this->createStub(PaymentRetryUrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('https://example.test/_wizard/pay/sub?fw_sig=x');

        $notifier = self::submissionMailer($mailer, new FieldValueMapper(), new IdentityTranslator(), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $calculator, contextProviders: [
            new PaymentMailContextProvider(new InMemorySubmissionPayments(), new CommerceFeature(true), new IdentityTranslator(), $urls),
        ]);
        $result = $notifier->sendStatusMail($submission, StatusMailType::PaymentReminder);

        return [$sent, $result];
    }
}
