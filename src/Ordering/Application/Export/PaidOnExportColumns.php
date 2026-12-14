<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Export;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Application\Order\OrdersOfSubmissionsInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportColumnsInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The day the money of an order came in, for a form paid in cash or by transfer; empty while it has not.
 *
 * @internal
 */
final readonly class PaidOnExportColumns implements SubmissionExportColumnsInterface
{
    private const string DOMAIN = 'yiggle_hive';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private OrderRepositoryInterface $orders,
        private OrdersOfSubmissionsInterface $ordersOfSubmissions,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function headers(FormInterface $form): array
    {
        return $this->applies($form) ? [$this->header()] : [];
    }

    #[\Override]
    public function cells(FormInterface $form, array $submissions): array
    {
        if ($submissions === [] || ! $this->applies($form)) {
            return [];
        }
        $uuids = array_map(static fn (SubmissionInterface $submission): string => $submission->getUuid(), $submissions);
        $orders = $this->ordersOfSubmissions->ordersOf($uuids);
        $header = $this->header();

        $cells = [];
        foreach ($uuids as $uuid) {
            $cells[$uuid] = [
                $header => $orders[$uuid]?->getPaidAt()?->format('Y-m-d') ?? '',
            ];
        }

        return $cells;
    }

    private function applies(FormInterface $form): bool
    {
        return $this->paymentSettings->settingsFor($form)->getPaymentMode() === PaymentMode::Offline
            && $this->orders->countByForm($form->getUuid()) > 0;
    }

    private function header(): string
    {
        return $this->translator->trans(self::DOMAIN . '.commerce.csv.paid_on', [], self::DOMAIN);
    }
}
