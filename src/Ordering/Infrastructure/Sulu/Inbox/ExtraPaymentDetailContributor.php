<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Sulu\Inbox;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Ordering\Application\Admin\ExtraPayment\ExtraPaymentKind;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Ordering\Application\ExtraPayment\ExtraPaymentsInterface;
use Yiggle\Hive\Ordering\Application\Refund\OrderRefunds;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Shared\Application\Money\MoneyFormatter;
use Yiggle\Hive\Submission\Application\Admin\NoticeTone;
use Yiggle\Hive\Submission\Application\Admin\SectionAction;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionDetailSection;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * One notice per payment the order does not keep, with *Send back…* for an editor who may refund, when the provider
 * can send money back.
 *
 * @internal
 */
final readonly class ExtraPaymentDetailContributor implements SubmissionDetailContributorInterface
{
    public const string DIALOG = 'extra_payment';

    private const string DOMAIN = 'admin';

    public function __construct(
        private ExtraPaymentsInterface $extraPayments,
        private OrderRefunds $orderRefunds,
        private ExtraPaymentAccess $access,
        private MoneyFormatter $money,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function sections(SubmissionInterface $submission, string $locale): array
    {
        $payments = $this->extraPayments->ofSubmissions([$submission->getUuid()])[$submission->getUuid()] ?? [];
        if ($payments === []) {
            return [];
        }
        $kind = ExtraPaymentKind::of($submission);
        $maySendBack = $this->access->maySendBack($submission);

        return array_map(fn (SubmissionPaymentInterface $payment): SubmissionDetailSection => $this->notice($submission, $payment, $kind, $maySendBack, $locale), $payments);
    }

    #[\Override]
    public function actionRoutes(): array
    {
        return [OrderingAdminKeys::EXTRA_PAYMENT_ROUTE];
    }

    #[\Override]
    public function timeline(SubmissionInterface $submission): array
    {
        return [];
    }

    private function notice(SubmissionInterface $submission, SubmissionPaymentInterface $payment, ExtraPaymentKind $kind, bool $maySendBack, string $locale): SubmissionDetailSection
    {
        $amount = $this->money->format($payment->getAmountMinor(), $payment->getCurrency(), $locale);
        $notice = SubmissionDetailSection::notice(NoticeTone::Problem, $this->trans('notice.' . $kind->value, $amount, $locale));
        if (! $maySendBack || ! $this->orderRefunds->canSendBack($payment)) {
            return $notice;
        }

        return $notice->withActions(new SectionAction(
            'send_back_' . $payment->getId(),
            $this->trans('action', $amount, $locale),
            OrderingAdminKeys::EXTRA_PAYMENT_ROUTE,
            [
                'uuid' => $submission->getUuid(),
                'paymentId' => $payment->getId(),
            ],
            dialog: self::DIALOG,
        ));
    }

    private function trans(string $key, string $amount, string $locale): string
    {
        return $this->translator->trans('yiggle_hive.commerce.extra_payment.' . $key, [
            '%amount%' => $amount,
        ], self::DOMAIN, $locale);
    }
}
