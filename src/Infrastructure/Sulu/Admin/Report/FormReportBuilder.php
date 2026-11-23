<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Report;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\MessageHandler\ProcessSubmissionHandler;
use Yiggle\FormWizardBundle\Application\Report\AnswerTally;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Export\ExportFilterFactory;

/**
 * Builds the rows of the report tab: registrations per payment status, answers per choice and the mails sent.
 * Answers count finished registrations only (paid, free or refunded after payment), so open payments do not inflate them.
 *
 * @internal
 *
 * @phpstan-type ReportRow array{id: string, section: string, label: string, count: int, amount: string}
 */
final readonly class FormReportBuilder
{
    /**
     * Statuses of submissions that were finished once; their confirmation has been (or will be) sent.
     */
    public const array FINISHED = [PaymentStatus::Completed, PaymentStatus::Refunded];

    private const string DOMAIN = 'admin';

    public function __construct(
        private WizardSubmissionRepository $submissions,
        private ExportFilterFactory $fields,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<ReportRow>
     */
    public function build(WizardFormInterface $form, string $locale): array
    {
        $finished = 0;
        $rows = $this->statusRows($form, $locale, $finished);

        return [...$rows, ...$this->answerRows($form, $locale), ...$this->mailRows($form, $locale, $finished)];
    }

    /**
     * @return list<ReportRow>
     */
    private function statusRows(WizardFormInterface $form, string $locale, int &$finished): array
    {
        $section = $this->trans('yiggle_form_wizard.report.section.status', $locale);
        $rows = [];
        $total = 0;

        $totals = $this->submissions->totalsByStatus($form->getUuid());
        usort($totals, static fn (array $a, array $b): int => self::statusOrder($a['status']) <=> self::statusOrder($b['status']));

        foreach ($totals as $line) {
            $total += $line['count'];
            if (\in_array($line['status'], self::FINISHED, true)) {
                $finished += $line['count'];
            }
            $rows[] = $this->row(
                'status.' . $line['status']->value . '.' . $line['currency'],
                $section,
                $this->translator->trans('yiggle_form_wizard.email.status.' . $line['status']->value, [], 'yiggle_form_wizard', $locale),
                $line['count'],
                self::money($line['cents'], $line['currency']),
            );
        }

        $rows[] = $this->row('status.total', $section, $this->trans('yiggle_form_wizard.report.total', $locale), $total);

        return $rows;
    }

    /**
     * @return list<ReportRow>
     */
    private function answerRows(WizardFormInterface $form, string $locale): array
    {
        $fields = $this->fields->choiceFields($form);
        if ($fields === []) {
            return [];
        }

        $tally = new AnswerTally($fields);
        foreach ($this->submissions->iterateDataByStatus($form->getUuid(), self::FINISHED) as $data) {
            $tally->add($data);
        }

        $rows = [];
        $groups = [];
        foreach ($fields as $field) {
            if ($field->group !== null && ! isset($groups[$field->groupKey()])) {
                $groups[$field->groupKey()] = true;
                $rows[] = $this->row(
                    'rows.' . $field->groupKey(),
                    $field->groupLabel,
                    $this->trans('yiggle_form_wizard.report.rows', $locale),
                    $tally->rows($field->groupKey()),
                );
            }

            foreach ($field->options as $option) {
                $rows[] = $this->row(
                    'answer.' . $field->key . '.' . $option['value'],
                    $field->label,
                    $option['label'] !== '' ? $option['label'] : $this->yesNo($option['value'], $locale),
                    $tally->count($field->key, $option['value']),
                );
            }
        }

        return $rows;
    }

    /**
     * The gap between finished registrations and sent confirmations shows mails that are still queued or failed.
     *
     * @return list<ReportRow>
     */
    private function mailRows(WizardFormInterface $form, string $locale, int $finished): array
    {
        $section = $this->trans('yiggle_form_wizard.report.section.mails', $locale);
        $sent = $this->submissions->sentNotificationCounts($form->getUuid());
        $confirmations = $sent[ProcessSubmissionHandler::TYPE] ?? 0;

        $rows = [
            $this->row('mail.confirmation', $section, $this->trans('yiggle_form_wizard.report.mail.confirmation', $locale), $confirmations),
            $this->row('mail.unsent', $section, $this->trans('yiggle_form_wizard.report.mail.unsent', $locale), max(0, $finished - $confirmations)),
        ];

        foreach (StatusMailType::cases() as $type) {
            if ($form->getStatusMail($type)->enabled || isset($sent[$type->value])) {
                $rows[] = $this->row('mail.' . $type->value, $section, $this->trans('yiggle_form_wizard.report.mail.' . $type->value, $locale), $sent[$type->value] ?? 0);
            }
        }

        return $rows;
    }

    /**
     * @return ReportRow
     */
    private function row(string $id, string $section, string $label, int $count, string $amount = ''): array
    {
        return [
            'id' => $id,
            'section' => $section,
            'label' => $label,
            'count' => $count,
            'amount' => $amount,
        ];
    }

    private function yesNo(string $value, string $locale): string
    {
        return $this->translator->trans($value === '1' ? 'yiggle_form_wizard.email.yes' : 'yiggle_form_wizard.email.no', [], 'yiggle_form_wizard', $locale);
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator->trans($key, [], self::DOMAIN, $locale);
    }

    private static function statusOrder(PaymentStatus $status): int
    {
        return (int) array_search($status, PaymentStatus::cases(), true);
    }

    private static function money(int $cents, string $currency): string
    {
        return \sprintf('%s %s', $currency === 'EUR' ? '€' : $currency, number_format($cents / 100, 2, ',', '.'));
    }
}
