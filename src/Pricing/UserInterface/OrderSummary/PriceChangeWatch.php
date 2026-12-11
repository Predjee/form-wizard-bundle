<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\UserInterface\OrderSummary;

use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Pricing\Application\OrderSummary\OrderSummaryNotice;
use Yiggle\Hive\Pricing\Application\OrderSummary\OrderSummaryNoticeKind;
use Yiggle\Hive\Pricing\Application\OrderSummary\QuotedPrices;

/**
 * Remembers the prices a visitor was shown and tells them once when one changed since.
 *
 * @internal
 */
final readonly class PriceChangeWatch
{
    private const string SESSION_KEY = 'yiggle_fw_quoted_prices_';

    private const string REQUEST_KEY = '_yiggle_fw_order_notices_';

    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    /**
     * @return list<OrderSummaryNotice>
     */
    public function notices(FormInterface $wizard, ReceiptInterface $receipt): array
    {
        $request = $this->requestStack->getCurrentRequest();
        // Only a visitor who already has a session: starting one here would make a cacheable form page private.
        if ($request === null || ! $request->hasPreviousSession()) {
            return [];
        }

        // The summary renders more than once per request (sidebar and mobile); the first render decides for all.
        $memoKey = self::REQUEST_KEY . $wizard->getUuid();
        $memo = $request->attributes->get($memoKey);
        if (\is_array($memo)) {
            return array_values(array_filter($memo, static fn (mixed $notice): bool => $notice instanceof OrderSummaryNotice));
        }

        $session = $request->getSession();
        $current = QuotedPrices::of($receipt);
        $stored = $session->get(self::SESSION_KEY . $wizard->getUuid());
        $notices = \is_array($stored) && $current->changedSince(new QuotedPrices(array_filter($stored, \is_int(...))))
            ? [new OrderSummaryNotice(OrderSummaryNoticeKind::PriceChanged)]
            : [];

        $session->set(self::SESSION_KEY . $wizard->getUuid(), $current->unitMinor);
        $request->attributes->set($memoKey, $notices);

        return $notices;
    }
}
