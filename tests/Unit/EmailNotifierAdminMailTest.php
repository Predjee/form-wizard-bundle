<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Service\FieldValueMapper;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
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

        $notifier = new EmailNotifier($mailer, $fieldValueMapper, $translationInterface, 'noreply@example.com', 'No Reply', new \Yiggle\FormWizardBundle\Application\Service\ConditionEvaluator(), $this->createStub(\Yiggle\FormWizardBundle\Application\Service\PriceCalculatorInterface::class));

        $wizard = $this->createStub(WizardFormInterface::class);

        $wizard->method('getMailBranding')->willReturn(new MailBranding());
        $wizard->method('getPaymentMode')->willReturn(\Yiggle\FormWizardBundle\Domain\Payment\PaymentMode::None);
        $wizard->method('isDisableAdminMails')->willReturn(false);
        $wizard->method('isDisableCustomerMails')->willReturn(true);
        $wizard->method('getReceivers')->willReturn([
            [
                'type' => 'receiver',
                'email' => 'admin@example.com',
                'name' => 'Admin',
                'receiverType' => 'to',
            ],
        ]);
        $wizard->method('getSteps')->willReturn([]);
        $wizard->method('getFromEmail')->willReturn(null);
        $wizard->method('getFromName')->willReturn(null);
        $wizard->method('getSubject')->willReturn(null);
        $wizard->method('getTitle')->willReturn('Test Wizard');
        $wizard->method('getMailTextAdmin')->willReturn(null);
        $wizard->method('isIncludeFormCopyInCustomerMail')->willReturn(false);

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([]);

        $notifier->notify($wizard, $submission);
    }
}
