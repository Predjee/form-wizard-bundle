<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Application\Contract\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Application\Service\ConditionEvaluator;
use Yiggle\FormWizardBundle\Application\Service\FieldValueMapper;
use Yiggle\FormWizardBundle\Commerce\Application\Mail\PaymentMailContextProvider;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Entity\WizardField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStep;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;
use Yiggle\FormWizardBundle\Domain\Model\ReceiptLine;
use Yiggle\FormWizardBundle\Domain\Model\WizardReceipt;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMail;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;
use Yiggle\FormWizardBundle\Infrastructure\Notification\EmailNotifier;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\InMemorySubmissionPayments;

final class EmailNotifierStatusMailTest extends TestCase
{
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

        self::assertSame('yiggle_form_wizard.email.status_mail.payment_reminder.subject', $sent[0]->getSubject());
        self::assertSame('<p>yiggle_form_wizard.email.status_mail.payment_reminder.text</p>', $sent[0]->getContext()['introText']);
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

        $notifier = new EmailNotifier($mailer, new FieldValueMapper(), new IdentityTranslator(), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $calculator, contextProviders: [
            new PaymentMailContextProvider(new InMemorySubmissionPayments(), new CommerceFeature(true), new IdentityTranslator(), $urls),
        ]);
        $result = $notifier->sendStatusMail($submission, StatusMailType::PaymentReminder);

        return [$sent, $result];
    }
}
