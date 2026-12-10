<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Admin\MessageHandler;

use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivity;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityLogInterface;
use Yiggle\Hive\Ordering\Application\Admin\Shop\InvalidShopSettings;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsAlertInterface;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Tax\Application\Admin\Message\RemoveTaxRateMessage;
use Yiggle\Hive\Tax\Application\Admin\TaxRateNotFound;
use Yiggle\Hive\Tax\Domain\Repository\TaxRateEntryRepositoryInterface;

/**
 * Removes an administrator's rate before it takes effect; once in force it stays, so what applied stays known.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveTaxRateMessageHandler
{
    public function __construct(
        private TaxRateEntryRepositoryInterface $entries,
        private ShopSettingsRepositoryInterface $settings,
        private OrderingActivityLogInterface $activityLog,
        private ShopSettingsAlertInterface $alert,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws TaxRateNotFound
     * @throws InvalidShopSettings
     */
    public function __invoke(RemoveTaxRateMessage $message): void
    {
        $entry = $this->entries->findById($message->id) ?? throw TaxRateNotFound::withId($message->id);
        if ($entry->hasTakenEffect($this->clock->now())) {
            throw InvalidShopSettings::for('id', 'yiggle_hive.commerce.shop_settings.errors.tax_rate_in_force');
        }

        $this->entries->remove($entry);

        $settings = $this->settings->find();
        $this->activityLog->record(OrderingActivity::taxRateRemoved($settings, $entry));
        $invoiceEmail = $settings?->getInvoiceEmail();
        $this->alert->sensitiveSettingsChanged([OrderingActivity::TAX_RATE], $invoiceEmail === null || $invoiceEmail === '' ? [] : [$invoiceEmail]);
    }
}
