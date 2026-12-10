<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Infrastructure\Mail\Symfony;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Mail\MailBranding;
use Yiggle\Hive\Form\Domain\Model\MailSettings;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Tests\Support\Notification\BuildsSubmissionMailer;

final class SubmissionMailerCustomerMailTest extends TestCase
{
    use BuildsSubmissionMailer;

    public function testItSendsCustomerMailWhenCustomerEmailFieldIsValid(): void
    {
        $fieldValueMapper = new FieldValueMapper();
        $translationInterface = $this->createStub(TranslatorInterface::class);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())
            ->method('send')
            ->with(self::isInstanceOf(TemplatedEmail::class));

        $notifier = self::submissionMailer($mailer, $fieldValueMapper, $translationInterface, 'noreply@example.com', 'No Reply', new \Yiggle\Hive\Form\Application\Condition\ConditionEvaluator(), $this->createStub(\Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface::class));

        $wizard = $this->createStub(WizardFormInterface::class);

        $wizard->method('getMailSettings')->willReturn(new MailSettings()
            ->withMailBranding(new MailBranding())
            ->withDisableAdminMails(true)
            ->withDisableCustomerMails(false)
            ->withCustomerEmailToField('email')
            ->withFromEmail(null)
            ->withFromName(null)
            ->withSubject(null)
            ->withMailTextCustomer(null)
            ->withIncludeFormCopyInCustomerMail(false));
        $field = new \Yiggle\Hive\Form\Domain\Model\WizardField('email-field');
        $field->setName('email');
        $field->setType('email');
        $step = new \Yiggle\Hive\Form\Domain\Model\WizardStep('contact');
        $step->addStepField(new \Yiggle\Hive\Form\Domain\Model\WizardStepField($step, $field));
        $wizard->method('getSteps')->willReturn([$step]);
        $wizard->method('getTitle')->willReturn('Test Wizard');

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([
            'contact' => [
                'email' => 'customer@example.com',
            ],
        ]);

        $notifier->sendSubmissionMails($wizard, $submission);
    }

    public function testItResendsTheCustomerMailOnRequest(): void
    {
        $fieldValueMapper = new FieldValueMapper();
        $translationInterface = $this->createStub(TranslatorInterface::class);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())
            ->method('send')
            ->with(self::isInstanceOf(TemplatedEmail::class));

        $notifier = self::submissionMailer($mailer, $fieldValueMapper, $translationInterface, 'noreply@example.com', 'No Reply', new \Yiggle\Hive\Form\Application\Condition\ConditionEvaluator(), $this->createStub(\Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface::class));

        $wizard = $this->createStub(WizardFormInterface::class);

        $wizard->method('getMailSettings')->willReturn(new MailSettings()
            ->withMailBranding(new MailBranding())
            ->withDisableAdminMails(true)
            ->withDisableCustomerMails(false)
            ->withCustomerEmailToField('email')
            ->withFromEmail(null)
            ->withFromName(null)
            ->withSubject(null)
            ->withMailTextCustomer(null)
            ->withIncludeFormCopyInCustomerMail(false));
        $field = new \Yiggle\Hive\Form\Domain\Model\WizardField('email-field');
        $field->setName('email');
        $field->setType('email');
        $step = new \Yiggle\Hive\Form\Domain\Model\WizardStep('contact');
        $step->addStepField(new \Yiggle\Hive\Form\Domain\Model\WizardStepField($step, $field));
        $wizard->method('getSteps')->willReturn([$step]);
        $wizard->method('getTitle')->willReturn('Test Wizard');

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([
            'contact' => [
                'email' => 'customer@example.com',
            ],
        ]);

        $submission->method('getForm')->willReturn($wizard);

        self::assertSame('customer@example.com', $notifier->customerAddress($submission));
        self::assertTrue($notifier->sendCustomerMail($submission));
    }
}
