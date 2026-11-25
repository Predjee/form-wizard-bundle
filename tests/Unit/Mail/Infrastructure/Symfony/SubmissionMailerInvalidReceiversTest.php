<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Infrastructure\Symfony;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Mail\MailBranding;
use Yiggle\FormWizardBundle\Form\Domain\Model\MailSettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Tests\Support\Mail\BuildsSubmissionMailer;

final class SubmissionMailerInvalidReceiversTest extends TestCase
{
    use BuildsSubmissionMailer;

    public function testItDoesNotSendAdminMailWhenAllReceiverEmailsAreInvalid(): void
    {
        $fieldValueMapper = new FieldValueMapper();
        $translationInterface = $this->createStub(TranslatorInterface::class);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $notifier = self::submissionMailer($mailer, $fieldValueMapper, $translationInterface, 'noreply@example.com', 'No Reply', new \Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator(), $this->createStub(\Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface::class));

        $wizard = $this->createStub(WizardFormInterface::class);

        $wizard->method('getMailSettings')->willReturn(new MailSettings()
            ->withMailBranding(new MailBranding())
            ->withDisableAdminMails(false)
            ->withDisableCustomerMails(true)
            ->withReceivers([
                [
                    'type' => 'receiver',
                    'email' => 'not-an-email',
                    'name' => 'Bad',
                    'receiverType' => 'to',
                ],
                [
                    'type' => 'receiver',
                    'email' => '',
                    'name' => 'Empty',
                    'receiverType' => 'cc',
                ],
            ])
            ->withFromEmail(null)
            ->withFromName(null)
            ->withSubject(null)
            ->withMailTextAdmin(null)
            ->withIncludeFormCopyInCustomerMail(false));
        $wizard->method('getSteps')->willReturn([]);
        $wizard->method('getTitle')->willReturn('Test Wizard');

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([]);

        $notifier->sendSubmissionMails($wizard, $submission);
    }
}
