<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\OrderSummary;

use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\FormWizardBundle\Commerce\Application\OrderSummary\OrderSummaryNotice;
use Yiggle\FormWizardBundle\Commerce\Application\OrderSummary\OrderSummaryNoticeKind;
use Yiggle\FormWizardBundle\Commerce\Application\OrderSummary\QuotedPrices;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;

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
    public function notices(WizardFormInterface $wizard, WizardReceiptInterface $receipt): array
    {
        $request = $this->requestStack->getCurrentRequest();
        // Only a visitor who already has a session: starting one here would make a cacheable form page private (ADR 018).
        if ($request === null || ! $request->hasPreviousSession()) {
            return [];
        }

        // The summary renders more than once per request (sidebar and mobile); the first render decides for all.
        $memoKey = self::REQUEST_KEY . $wizard->getUuid();
        $memo = $request->attributes->get($memoKey);
        if (\is_array($memo)) {
            /** @var list<OrderSummaryNotice> $memo */
            return $memo;
        }

        $session = $request->getSession();
        $current = QuotedPrices::of($receipt);
        $stored = $session->get(self::SESSION_KEY . $wizard->getUuid());
        $notices = \is_array($stored) && $current->changedSince(new QuotedPrices(array_filter($stored, \is_int(...))))
            ? [new OrderSummaryNotice(OrderSummaryNoticeKind::PriceChanged)]
            : [];

        $session->set(self::SESSION_KEY . $wizard->getUuid(), $current->unitCents);
        $request->attributes->set($memoKey, $notices);

        return $notices;
    }
}
