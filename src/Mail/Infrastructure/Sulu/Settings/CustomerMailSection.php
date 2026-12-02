<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Form\Application\Admin\AdminConditionParser;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsBlockType;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Admin\EmailFieldProvider;

/**
 * The confirmation mail to the person who filled in the form.
 *
 * @internal
 */
final readonly class CustomerMailSection implements FormSettingsSectionInterface
{
    public function __construct(
        private ConditionFieldTypes $conditionFieldTypes,
        private CommerceFeature $commerce,
        private AdminConditionParser $conditions,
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
        return 200;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.form.email.section_customer')
            ->help('yiggle_form_wizard.form.email.section_customer_info');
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

    /**
     * The send switch (ADR 015) is derived from the stored disable flag and never stored itself.
     */
    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $mail = $form->getMailSettings();

        return [
            'sendCustomerMails' => ! $mail->isDisableCustomerMails(),
            'disableCustomerMails' => $mail->isDisableCustomerMails(),
            'customerEmailToField' => $mail->getCustomerEmailToField(),
            'customerSubject' => $mail->getCustomerSubject(),
            'mailTextCustomer' => $mail->getMailTextCustomer(),
            'customerTextBlocks' => array_map(static fn (array $block): array => [
                'type' => 'text_block',
                'text' => $block['text'],
                'conditions' => $block['conditions'] ?? null,
            ], $mail->getCustomerTextBlocks()),
            'includeFormCopyInCustomerMail' => $mail->isIncludeFormCopyInCustomerMail(),
            'includeReceiptInCustomerMail' => $mail->isIncludeReceiptInCustomerMail(),
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $values = new SettingsPayload($payload);
        $mail = $form->getMailSettings();
        // Sulu sends the stored disable flag back next to the switch, so the switch wins.
        $send = $values->bool('sendCustomerMails');

        $mail = $mail
            ->withDisableCustomerMails($send !== null ? ! $send : ($values->bool('disableCustomerMails') ?? $mail->isDisableCustomerMails()))
            ->withCustomerEmailToField($values->stringOr('customerEmailToField', $mail->getCustomerEmailToField()))
            ->withCustomerSubject($values->stringOr('customerSubject', $mail->getCustomerSubject()))
            ->withMailTextCustomer($values->stringOr('mailTextCustomer', $mail->getMailTextCustomer()))
            ->withIncludeFormCopyInCustomerMail($values->bool('includeFormCopyInCustomerMail') ?? $mail->isIncludeFormCopyInCustomerMail())
            ->withIncludeReceiptInCustomerMail($values->bool('includeReceiptInCustomerMail') ?? $mail->isIncludeReceiptInCustomerMail());

        $blocks = $values->rows('customerTextBlocks');
        if ($blocks !== null) {
            $mail = $mail->withCustomerTextBlocks($this->textBlocks($blocks));
        }

        $form->setMailSettings($mail);
    }

    /**
     * Blocks without text are dropped, so an editor can leave an empty block behind.
     *
     * @param list<array<string, mixed>> $blocks
     * @return list<array{text: string, conditions?: array<string, mixed>}>
     */
    private function textBlocks(array $blocks): array
    {
        $result = [];
        foreach ($blocks as $index => $block) {
            $values = new SettingsPayload($block);
            $text = $values->string('text') ?? '';
            if (trim(strip_tags($text)) === '') {
                continue;
            }

            $conditions = $this->conditions->parse($values->object('conditions'), \sprintf('text block %d', $index + 1));
            $result[] = $conditions === null ? [
                'text' => $text,
            ] : [
                'text' => $text,
                'conditions' => $conditions->toArray(),
            ];
        }

        return $result;
    }
}
