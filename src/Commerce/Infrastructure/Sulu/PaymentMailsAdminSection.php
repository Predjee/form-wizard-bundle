<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu;

use Yiggle\FormWizardBundle\Application\Exception\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Commerce\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMail;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service\WizardFormAdminSectionInterface;

/**
 * The payment failed and payment reminder mails of the form admin. They are stored in the form's mail settings
 * under their lifecycle mail key, so only the admin fields live here.
 */
final readonly class PaymentMailsAdminSection implements WizardFormAdminSectionInterface
{
    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $failed = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentFailed);
        $reminder = $form->getMailSettings()->getStatusMail(StatusMailType::PaymentReminder);

        return [
            'failedMailEnabled' => $failed->enabled,
            'failedMailSubject' => $failed->subject,
            'failedMailText' => $failed->text,
            'reminderMailEnabled' => $reminder->enabled,
            'reminderMailAfterHours' => $reminder->afterHours,
            'reminderMailSubject' => $reminder->subject,
            'reminderMailText' => $reminder->text,
        ];
    }

    /**
     * A missing flag or delay keeps what is stored; subject and text follow the payload, as the admin always
     * sends them.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $settings = $form->getMailSettings();

        try {
            $settings = $settings
                ->withStatusMail(StatusMailType::PaymentFailed, self::statusMail(
                    $settings->getStatusMail(StatusMailType::PaymentFailed),
                    $payload,
                    'failedMail',
                ))
                ->withStatusMail(StatusMailType::PaymentReminder, self::statusMail(
                    $settings->getStatusMail(StatusMailType::PaymentReminder),
                    $payload,
                    'reminderMail',
                ));
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidWizardDefinition($exception->getMessage(), 0, $exception);
        }

        $form->setMailSettings($settings);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function statusMail(StatusMail $current, array $payload, string $prefix): StatusMail
    {
        $enabled = $payload[$prefix . 'Enabled'] ?? null;
        $subject = $payload[$prefix . 'Subject'] ?? null;
        $text = $payload[$prefix . 'Text'] ?? null;
        $afterHours = $payload[$prefix . 'AfterHours'] ?? null;

        return new StatusMail(
            \is_bool($enabled) ? $enabled : $current->enabled,
            \is_string($subject) && trim($subject) !== '' ? $subject : null,
            \is_string($text) && trim(strip_tags($text)) !== '' ? $text : null,
            \is_int($afterHours) ? $afterHours : $current->afterHours,
        );
    }
}
