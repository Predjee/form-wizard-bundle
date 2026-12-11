<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings;

use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validator\ValidatorInterface;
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
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * The mail to the organisation for every submission, and who receives it.
 *
 * @internal
 */
final readonly class AdminMailSection implements FormSettingsSectionInterface, FormSettingsSummaryInterface
{
    public function __construct(
        private ConditionFieldTypes $conditionFieldTypes,
        private FormPaymentProfileInterface $payments,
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
        $section->title('yiggle_hive.form.email.section_admin')
            ->help('yiggle_hive.form.email.section_admin_info');
        $section->switch('sendAdminMails', 'yiggle_hive.form.switches.send_admin_mails');

        $fieldTypes = json_encode($this->conditionFieldTypes->all(), \JSON_THROW_ON_ERROR);
        $section->blocks('receivers', 'yiggle_hive.form.email.receivers')
            ->help('yiggle_hive.form.email.receivers_info')
            ->blockType('receiver', null, static function (SettingsBlockType $receiver) use ($fieldTypes): void {
                $receiver->singleSelect('receiverType', 'yiggle_hive.form.email.receiver_type')->required()->colspan(4)
                    ->choices([
                        'to' => 'yiggle_hive.form.email.choices.to',
                        'cc' => 'yiggle_hive.form.email.choices.cc',
                        'bcc' => 'yiggle_hive.form.email.choices.bcc',
                    ]);
                $receiver->email('email', 'yiggle_hive.form.email.receiver_email')->required()->colspan(4);
                $receiver->text('name', 'yiggle_hive.form.email.receiver_name')->colspan(4);
                $receiver->field('conditions', 'hive_condition', 'yiggle_hive.form.condition.receiver_title')
                    ->param('field_types', $fieldTypes)
                    ->param('scope', 'receiver');
            });

        $section->field('subject', 'hive_mail_subject', 'yiggle_hive.form.email.subject_admin');
        $section->field('mailTextAdmin', 'hive_mail_text', 'yiggle_hive.form.email.admin_email_text');
        $section->checkbox('includeFormCopyInAdminMail', 'yiggle_hive.form.email.include_copy_admin')->colspan(6);
        if ($this->payments->offersPrices()) {
            $section->checkbox('includeReceiptInAdminMail', 'yiggle_hive.form.email.include_receipt')->colspan(6);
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
    public function write(FormInterface $form, array $payload): void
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

        $form->changeMailSettings($mail);
    }

    /**
     * Who receives the mail: the first direct receiver, and how many more.
     */
    #[\Override]
    public function summary(FormInterface $form): SettingsSummary
    {
        $mail = $form->getMailSettings();
        $receivers = array_values(array_filter($mail->getReceivers(), static fn (array $receiver): bool => trim($receiver['email']) !== ''));
        usort($receivers, static fn (array $a, array $b): int => (($a['receiverType'] ?? 'to') !== 'to') <=> (($b['receiverType'] ?? 'to') !== 'to'));
        $missing = ! $mail->isDisableAdminMails() && $receivers === [];

        return new SettingsSummary('yiggle_hive.form.email.section_admin_summary', [
            'state' => match (true) {
                $mail->isDisableAdminMails() => 'off',
                $missing => 'missing',
                default => 'on',
            },
            'to' => $receivers === [] ? '' : $receivers[0]['email'],
            'more' => max(0, \count($receivers) - 1),
        ], $missing ? 'yiggle_hive.form.overview.warnings.no_receivers' : null);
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
            throw InvalidFormDefinition::forSetting('receivers', 'yiggle_hive.form.email.receiver_email_invalid');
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
