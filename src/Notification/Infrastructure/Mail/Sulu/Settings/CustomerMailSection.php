<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\AdminConditionParser;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsBlockType;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsPayload;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Admin\EmailFieldProvider;

/**
 * The confirmation mail to the person who filled in the form.
 *
 * @internal
 */
final readonly class CustomerMailSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
{
    public function __construct(
        private ConditionFieldTypes $conditionFieldTypes,
        private FormPaymentProfileInterface $payments,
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
        $section->title('yiggle_hive.form.email.section_customer')
            ->help('yiggle_hive.form.email.section_customer_info');
        $section->switch('sendCustomerMails', 'yiggle_hive.form.switches.send_customer_mails')->colspan(6);
        $section->singleSelect('customerEmailToField', 'yiggle_hive.form.email.customer_email_field')->colspan(6)
            ->choicesFrom(EmailFieldProvider::class);
        $section->field('customerSubject', 'hive_mail_subject', 'yiggle_hive.form.email.subject_customer');
        $section->field('mailTextCustomer', 'hive_mail_text', 'yiggle_hive.form.email.customer_email_text');

        $fieldTypes = json_encode($this->conditionFieldTypes->all(), \JSON_THROW_ON_ERROR);
        $section->blocks('customerTextBlocks', 'yiggle_hive.form.email.text_blocks')
            ->help('yiggle_hive.form.email.text_blocks_info')
            ->blockType('text_block', 'yiggle_hive.form.email.text_block', static function (SettingsBlockType $block) use ($fieldTypes): void {
                $block->field('text', 'hive_mail_text', 'yiggle_hive.form.email.text_block_text');
                $block->field('conditions', 'hive_condition', 'yiggle_hive.form.condition.text_block_title')
                    ->param('field_types', $fieldTypes)
                    ->param('scope', 'text_block');
            });

        $section->switch('includeFormCopyInCustomerMail', 'yiggle_hive.form.email.include_copy')->colspan(6);
        if ($this->payments->offersPrices()) {
            $section->switch('includeReceiptInCustomerMail', 'yiggle_hive.form.email.include_receipt')->colspan(6)
                ->visibleIf(MailFormFacts::RECEIPT_APPLIES);
        }
    }

    /**
     * The send switch is derived from the stored disable flag and never stored itself.
     */
    #[\Override]
    public function read(FormInterface $form): array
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
    public function write(FormInterface $form, array $payload): void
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

        $form->changeMailSettings($mail);
    }

    /**
     * Which answer the confirmation goes to, by the label of its field; a removed field counts as none chosen.
     */
    #[\Override]
    public function summary(FormInterface $form): SettingsSummary
    {
        $mail = $form->getMailSettings();
        $label = $this->fieldLabel($form, $mail->getCustomerEmailToField() ?? '');

        $missing = ! $mail->isDisableCustomerMails() && $label === null;

        return new SettingsSummary('yiggle_hive.form.email.section_customer_summary', [
            'state' => match (true) {
                $mail->isDisableCustomerMails() => 'off',
                $missing => 'missing',
                default => 'on',
            },
            'field' => $label ?? '',
        ], $missing ? 'yiggle_hive.form.overview.warnings.no_customer_address' : null);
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

    private function fieldLabel(FormInterface $form, string $name): ?string
    {
        if ($name === '') {
            return null;
        }
        foreach ($form->getOrderedSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($field->getName() === $name) {
                    $label = trim($field->getLabel() ?? '');

                    return $label === '' ? $name : $label;
                }
            }
        }

        return null;
    }
}
