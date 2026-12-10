<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\Mail;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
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
    public function variableNames(): array
    {
        return [self::TOTAL];
    }

    #[\Override]
    public function variables(FormInterface $form, SubmissionInterface $submission, ReceiptInterface $receipt): array
    {
        $currency = $submission->getCurrency();
        $total = \sprintf('%s %s', $currency === 'EUR' ? '€' : $currency, number_format($receipt->getTotalCents() / 100, 2, ',', '.'));

        return [
            self::TOTAL => $total,
            'totaal' => $total,
        ];
    }
}
