<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\Mail;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Shared\Domain\Money\Currency;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The `{{total}}` mail variable (`{{totaal}}` in Dutch).
 *
 * @internal
 */
final readonly class TotalMailContextProvider implements MailContextProviderInterface
{
    private const string TOTAL = 'total';

    #[\Override]
    public function context(FormInterface $form, SubmissionInterface $submission, bool $statusMail): array
    {
        return [];
    }

    #[\Override]
    public function variableNames(FormInterface $form): array
    {
        return [self::TOTAL];
    }

    #[\Override]
    public function variables(FormInterface $form, SubmissionInterface $submission, ReceiptInterface $receipt): array
    {
        if ($receipt->getCurrency() === '') {
            return [
                self::TOTAL => '',
                'totaal' => '',
            ];
        }
        $currency = Currency::of($receipt->getCurrency());
        $total = \sprintf('%s %s', $currency->code === 'EUR' ? '€' : $currency->code, number_format((float) $currency->toDecimal($receipt->getTotalMinor()), $currency->fractionDigits, ',', '.'));

        return [
            self::TOTAL => $total,
            'totaal' => $total,
        ];
    }
}
