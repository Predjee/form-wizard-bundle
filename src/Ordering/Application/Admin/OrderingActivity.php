<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin;

use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Tax\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Tax\Domain\Model\TaxRatePercentage;

/**
 * An admin change to the shop settings, a refund or a payment received by hand for the activity log. Carries the id and title instead of the
 * entity, so the entry outlives what it describes.
 *
 * @internal
 */
final readonly class OrderingActivity
{
    public const string SHOP_SETTINGS_ID = 'shop';

    public const string TAX_RATE = 'taxRate';

    /**
     * @param array<string, mixed> $context stored with the entry, such as the old and new values of a change
     */
    private function __construct(
        public OrderingActivityType $type,
        public string $uuid,
        public string $title,
        public array $context = [],
    ) {
    }

    /**
     * Logged on the submission, titled with its form, like the other changes to a submission.
     */
    public static function refunded(RefundInterface $refund): self
    {
        $submission = $refund->getOrder()->getSubmission();

        return new self(OrderingActivityType::SubmissionRefunded, $submission->getUuid(), $submission->getForm()->getTitle(), [
            'refundId' => $refund->getId(),
            'amountMinor' => $refund->getAmountMinor(),
            'currency' => $refund->getAmount()->currency,
        ]);
    }

    public static function paymentReceived(OrderInterface $order, \DateTimeImmutable $receivedOn): self
    {
        $submission = $order->getSubmission();

        return new self(OrderingActivityType::PaymentReceived, $submission->getUuid(), $submission->getForm()->getTitle(), [
            'orderId' => $order->getId(),
            'receivedOn' => $receivedOn->format('Y-m-d'),
            'amountMinor' => $order->getTotal()->minor,
            'currency' => $order->getCurrency(),
        ]);
    }

    public static function paymentReceiptUndone(OrderInterface $order): self
    {
        $submission = $order->getSubmission();

        return new self(OrderingActivityType::PaymentReceiptUndone, $submission->getUuid(), $submission->getForm()->getTitle(), [
            'orderId' => $order->getId(),
        ]);
    }

    /**
     * @param array<string, array{old: string|int|bool|null, new: string|int|bool|null}> $changes by setting name
     */
    public static function shopSettingsModified(ShopSettings $settings, array $changes): self
    {
        return new self(OrderingActivityType::ShopSettingsModified, self::SHOP_SETTINGS_ID, $settings->getCompanyName() ?? '', [
            'changes' => $changes,
        ]);
    }

    /**
     * Logged as a change of the shop settings: the entry as the old value when removed, as the new one when added.
     */
    public static function taxRateAdded(?ShopSettings $settings, TaxRateEntry $entry): self
    {
        return self::shopSettingsModified($settings ?? new ShopSettings(), [
            self::TAX_RATE => [
                'old' => null,
                'new' => self::describe($entry),
            ],
        ]);
    }

    public static function taxRateRemoved(?ShopSettings $settings, TaxRateEntry $entry): self
    {
        return self::shopSettingsModified($settings ?? new ShopSettings(), [
            self::TAX_RATE => [
                'old' => self::describe($entry),
                'new' => null,
            ],
        ]);
    }

    /**
     * Such as `NL standard 9% from 2027-01-01`.
     */
    private static function describe(TaxRateEntry $entry): string
    {
        return \sprintf(
            '%s %s %s%% from %s',
            $entry->getCountry(),
            $entry->getCategory()->value,
            TaxRatePercentage::fromPpm($entry->getRatePpm()),
            $entry->getValidFrom()->format('Y-m-d'),
        );
    }
}
