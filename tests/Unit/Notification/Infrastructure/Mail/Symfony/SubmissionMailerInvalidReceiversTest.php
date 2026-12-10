<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Infrastructure\Mail\Symfony;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Mail\MailBranding;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\MailSettings;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Tests\Support\Notification\BuildsSubmissionMailer;

final class SubmissionMailerInvalidReceiversTest extends TestCase
{
    use BuildsSubmissionMailer;

    public function testItDoesNotSendAdminMailWhenAllReceiverEmailsAreInvalid(): void
    {
        $fieldValueMapper = new FieldValueMapper();
        $translationInterface = $this->createStub(TranslatorInterface::class);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');

        $notifier = self::submissionMailer($mailer, $fieldValueMapper, $translationInterface, 'noreply@example.com', 'No Reply', new \Yiggle\Hive\Form\Application\Condition\ConditionEvaluator(), $this->createStub(\Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface::class));

        $wizard = $this->createStub(FormInterface::class);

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

        $submission = $this->createStub(SubmissionInterface::class);

        $submission->method('answeredForm')->willReturnArgument(0);
        $submission->method('getData')->willReturn([]);

        $notifier->sendSubmissionMails($wizard, $submission);
    }
}
