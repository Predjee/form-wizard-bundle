<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings;

use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\AdminConditionParser;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsBlockType;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * The mail to the organisation for every submission, and who receives it.
 *
 * @internal
 */
final readonly class AdminMailSection implements FormSettingsSectionInterface
{
    public function __construct(
        private ConditionFieldTypes $conditionFieldTypes,
        private CommerceFeature $commerce,
        private AdminConditionParser $conditions,
        private ValidatorInterface $validator,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'mail.admin_mail';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return [
            'sendAdminMails', 'disableAdminMails', 'subject', 'mailTextAdmin', 'includeFormCopyInAdminMail',
            'includeReceiptInAdminMail', 'receivers',
        ];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::EMAILS;
    }

    #[\Override]
    public function position(): int
    {
        return 100;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.email.section_admin')
            ->help('yiggle_form_wizard.form.email.section_admin_info');
        $section->switch('sendAdminMails', 'yiggle_form_wizard.form.switches.send_admin_mails')
            ->help('yiggle_form_wizard.form.switches.send_admin_mails_info');

        $fieldTypes = json_encode($this->conditionFieldTypes->all(), \JSON_THROW_ON_ERROR);
        $section->blocks('receivers', 'yiggle_form_wizard.form.email.receivers')
            ->help('yiggle_form_wizard.form.email.receivers_info')
            ->blockType('receiver', null, static function (SettingsBlockType $receiver) use ($fieldTypes): void {
                $receiver->singleSelect('receiverType', 'yiggle_form_wizard.form.email.receiver_type')->required()->colspan(4)
                    ->choices([
                        'to' => 'yiggle_form_wizard.form.email.choices.to',
                        'cc' => 'yiggle_form_wizard.form.email.choices.cc',
                        'bcc' => 'yiggle_form_wizard.form.email.choices.bcc',
                    ]);
                $receiver->email('email', 'yiggle_form_wizard.form.email.receiver_email')->required()->colspan(4);
                $receiver->text('name', 'yiggle_form_wizard.form.email.receiver_name')->colspan(4);
                $receiver->field('conditions', 'fw_condition', 'yiggle_form_wizard.form.condition.receiver_title')
                    ->param('field_types', $fieldTypes)
                    ->param('scope', 'receiver');
            });

        $section->field('subject', 'fw_mail_subject', 'yiggle_form_wizard.form.email.subject_admin');
        $section->field('mailTextAdmin', 'fw_mail_text', 'yiggle_form_wizard.form.email.admin_email_text');
        $section->checkbox('includeFormCopyInAdminMail', 'yiggle_form_wizard.form.email.include_copy_admin')->colspan(6);
        if ($this->commerce->isEnabled()) {
            $section->checkbox('includeReceiptInAdminMail', 'yiggle_form_wizard.form.email.include_receipt')->colspan(6);
        }
    }

    /**
     * The send switch (ADR 015) is derived from the stored disable flag and never stored itself.
     */
    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $mail = $form->getMailSettings();

        return [
            'sendAdminMails' => ! $mail->isDisableAdminMails(),
            'disableAdminMails' => $mail->isDisableAdminMails(),
            'subject' => $mail->getSubject(),
            'mailTextAdmin' => $mail->getMailTextAdmin(),
            'includeFormCopyInAdminMail' => $mail->isIncludeFormCopyInAdminMail(),
            'includeReceiptInAdminMail' => $mail->isIncludeReceiptInAdminMail(),
            'receivers' => array_values(array_map(static fn (array $receiver): array => [
                'type' => $receiver['type'],
                'email' => $receiver['email'],
                'name' => $receiver['name'] ?? null,
                'receiverType' => $receiver['receiverType'] ?? $receiver['type'],
                'conditions' => $receiver['conditions'] ?? null,
            ], $mail->getReceivers())),
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $mail = $form->getMailSettings();
        // Sulu sends the stored disable flag back next to the switch, so the switch wins.
        $send = $values->bool('sendAdminMails');

        $mail = $mail
            ->withDisableAdminMails($send !== null ? ! $send : ($values->bool('disableAdminMails') ?? $mail->isDisableAdminMails()))
            ->withSubject($values->stringOr('subject', $mail->getSubject()))
            ->withMailTextAdmin($values->stringOr('mailTextAdmin', $mail->getMailTextAdmin()))
            ->withIncludeFormCopyInAdminMail($values->bool('includeFormCopyInAdminMail') ?? $mail->isIncludeFormCopyInAdminMail())
            ->withIncludeReceiptInAdminMail($values->bool('includeReceiptInAdminMail') ?? $mail->isIncludeReceiptInAdminMail());

        $receivers = $values->rows('receivers');
        if ($receivers !== null) {
            $mail = $mail->withReceivers(array_map($this->receiver(...), $receivers));
        }

        $form->setMailSettings($mail);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{type: string, email: string, name: string|null, receiverType: string, conditions?: array<string, mixed>}
     */
    private function receiver(array $row): array
    {
        $values = new SettingsPayload($row);
        $email = $values->string('email') ?? '';
        if ($this->validator->validate($email, [new NotBlank(), new Email()])->count() > 0) {
            throw InvalidWizardDefinition::forSetting('receivers', 'yiggle_form_wizard.form.email.receiver_email_invalid');
        }

        $receiver = [
            'email' => $email,
            'name' => $values->string('name'),
            'receiverType' => $values->string('receiverType') ?? 'to',
            'type' => $values->string('type') ?? 'receiver',
        ];
        $conditions = $this->conditions->parse($values->object('conditions'), $email)?->toArray();

        return $conditions === null ? $receiver : $receiver + [
            'conditions' => $conditions,
        ];
    }
}
