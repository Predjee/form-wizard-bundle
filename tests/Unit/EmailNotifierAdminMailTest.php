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

final class EmailNotifierAdminMailTest extends TestCase
{
    public function testItSendsAdminMailWhenReceiversContainValidEmail(): void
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
            ->withDisableAdminMails(false)
            ->withDisableCustomerMails(true)
            ->withReceivers([
                [
                    'type' => 'receiver',
                    'email' => 'admin@example.com',
                    'name' => 'Admin',
                    'receiverType' => 'to',
                ],
            ])
            ->withFromEmail(null)
            ->withFromName(null)
            ->withSubject(null)
            ->withMailTextAdmin(null)
            ->withIncludeFormCopyInCustomerMail(false));
        $wizard->method('getPaymentSettings')->willReturn(new PaymentSettings()
            ->withPaymentMode(\Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode::None));
        $wizard->method('getSteps')->willReturn([]);
        $wizard->method('getTitle')->willReturn('Test Wizard');

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([]);

        $notifier->notify($wizard, $submission);
    }
}
