<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsBlockType;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionFieldTypes;

/**
 * The mail to the organisation for every submission, and who receives it.
 *
 * @internal
 */
final readonly class AdminMailSection extends FormSettingsMapperSection
{
    public function __construct(
        private ConditionFieldTypes $conditionFieldTypes,
        private CommerceFeature $commerce,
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
        return 300;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.email.section_admin');
        $section->switch('sendAdminMails', 'yiggle_form_wizard.form.switches.send_admin_mails')
            ->help('yiggle_form_wizard.form.switches.send_admin_mails_info');
        $section->field('subject', 'fw_mail_subject', 'yiggle_form_wizard.form.email.subject_admin');
        $section->field('mailTextAdmin', 'fw_mail_text', 'yiggle_form_wizard.form.email.admin_email_text');
        $section->checkbox('includeFormCopyInAdminMail', 'yiggle_form_wizard.form.email.include_copy_admin')->colspan(6);
        if ($this->commerce->isEnabled()) {
            $section->checkbox('includeReceiptInAdminMail', 'yiggle_form_wizard.form.email.include_receipt')->colspan(6);
        }

        $fieldTypes = json_encode($this->conditionFieldTypes->all(), \JSON_THROW_ON_ERROR);
        $section->blocks('receivers', 'yiggle_form_wizard.form.email.receivers')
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
    }
}
