<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Service\FieldValueMapper;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Model\Form\MailSettings;
use Yiggle\FormWizardBundle\Domain\Notification\MailBranding;
use Yiggle\FormWizardBundle\Infrastructure\Notification\EmailNotifier;

final class EmailNotifierCustomerMailTest extends TestCase
{
    public function testItSendsCustomerMailWhenCustomerEmailFieldIsValid(): void
    {
        $fieldValueMapper = new FieldValueMapper();
        $translationInterface = $this->createStub(TranslatorInterface::class);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())
            ->method('send')
            ->with(self::isInstanceOf(TemplatedEmail::class));

        $notifier = new EmailNotifier($mailer, $fieldValueMapper, $translationInterface, 'noreply@example.com', 'No Reply', new \Yiggle\FormWizardBundle\Application\Service\ConditionEvaluator(), $this->createStub(\Yiggle\FormWizardBundle\Application\Contract\PriceCalculatorInterface::class));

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
        $wizard->method('getPaymentSettings')->willReturn(new PaymentSettings()
            ->withPaymentMode(\Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode::None));
        $field = new \Yiggle\FormWizardBundle\Domain\Entity\WizardField('email-field');
        $field->setName('email');
        $field->setType('email');
        $step = new \Yiggle\FormWizardBundle\Domain\Entity\WizardStep('contact');
        $step->addStepField(new \Yiggle\FormWizardBundle\Domain\Entity\WizardStepField($step, $field));
        $wizard->method('getSteps')->willReturn([$step]);
        $wizard->method('getTitle')->willReturn('Test Wizard');

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([
            'contact' => [
                'email' => 'customer@example.com',
            ],
        ]);

        $notifier->notify($wizard, $submission);
    }

    public function testItResendsTheCustomerMailOnRequest(): void
    {
        $fieldValueMapper = new FieldValueMapper();
        $translationInterface = $this->createStub(TranslatorInterface::class);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())
            ->method('send')
            ->with(self::isInstanceOf(TemplatedEmail::class));

        $notifier = new EmailNotifier($mailer, $fieldValueMapper, $translationInterface, 'noreply@example.com', 'No Reply', new \Yiggle\FormWizardBundle\Application\Service\ConditionEvaluator(), $this->createStub(\Yiggle\FormWizardBundle\Application\Contract\PriceCalculatorInterface::class));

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
        $wizard->method('getPaymentSettings')->willReturn(new PaymentSettings()
            ->withPaymentMode(\Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode::None));
        $field = new \Yiggle\FormWizardBundle\Domain\Entity\WizardField('email-field');
        $field->setName('email');
        $field->setType('email');
        $step = new \Yiggle\FormWizardBundle\Domain\Entity\WizardStep('contact');
        $step->addStepField(new \Yiggle\FormWizardBundle\Domain\Entity\WizardStepField($step, $field));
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
