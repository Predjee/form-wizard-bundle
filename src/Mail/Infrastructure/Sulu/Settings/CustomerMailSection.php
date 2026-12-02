<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsMapperSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsBlockType;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Admin\EmailFieldProvider;

/**
 * The confirmation mail to the person who filled in the form.
 *
 * @internal
 */
final readonly class CustomerMailSection extends FormSettingsMapperSection
{
    public function __construct(
        private ConditionFieldTypes $conditionFieldTypes,
        private CommerceFeature $commerce,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'mail.customer_mail';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return [
            'sendCustomerMails', 'disableCustomerMails', 'customerEmailToField', 'customerSubject',
            'mailTextCustomer', 'customerTextBlocks', 'includeFormCopyInCustomerMail', 'includeReceiptInCustomerMail',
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
        return 400;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.email.section_customer');
        $section->switch('sendCustomerMails', 'yiggle_form_wizard.form.switches.send_customer_mails')
            ->help('yiggle_form_wizard.form.switches.send_customer_mails_info');
        $section->singleSelect('customerEmailToField', 'yiggle_form_wizard.form.email.customer_email_field')
            ->choicesFrom(EmailFieldProvider::class);
        $section->field('customerSubject', 'fw_mail_subject', 'yiggle_form_wizard.form.email.subject_customer');
        $section->field('mailTextCustomer', 'fw_mail_text', 'yiggle_form_wizard.form.email.customer_email_text');

        $fieldTypes = json_encode($this->conditionFieldTypes->all(), \JSON_THROW_ON_ERROR);
        $section->blocks('customerTextBlocks', 'yiggle_form_wizard.form.email.text_blocks')
            ->help('yiggle_form_wizard.form.email.text_blocks_info')
            ->blockType('text_block', 'yiggle_form_wizard.form.email.text_block', static function (SettingsBlockType $block) use ($fieldTypes): void {
                $block->field('text', 'fw_mail_text', 'yiggle_form_wizard.form.email.text_block_text');
                $block->field('conditions', 'fw_condition', 'yiggle_form_wizard.form.condition.text_block_title')
                    ->param('field_types', $fieldTypes)
                    ->param('scope', 'text_block');
            });

        $section->checkbox('includeFormCopyInCustomerMail', 'yiggle_form_wizard.form.email.include_copy')->colspan(6);
        if ($this->commerce->isEnabled()) {
            $section->checkbox('includeReceiptInCustomerMail', 'yiggle_form_wizard.form.email.include_receipt')->colspan(6);
        }
    }
}
