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
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tax\Application\Admin\Message\AddTaxRateMessage;
use Yiggle\Hive\Tax\Application\Admin\SellerTaxRateSchedule;
use Yiggle\Hive\Tax\Application\SellerTaxProfileInterface;
use Yiggle\Hive\Tax\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Tax\Domain\Model\TaxRatePercentage;
use Yiggle\Hive\Tax\Domain\Repository\TaxRateEntryRepositoryInterface;

/**
 * Adds a rate for the seller's country, or for another member state. A start date in the past would rewrite what
 * applied then, so the earliest start is today. Any category with a rate can be added, also one the bundled data does
 * not know for the country.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class AddTaxRateMessageHandler
{
    private const string ERROR = 'yiggle_hive.commerce.shop_settings.errors.';

    public function __construct(
        private TaxRateEntryRepositoryInterface $entries,
        private SellerTaxProfileInterface $seller,
        private ShopSettingsRepositoryInterface $settings,
        private OrderingActivityLogInterface $activityLog,
        private ShopSettingsAlertInterface $alert,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidShopSettings
     */
    public function __invoke(AddTaxRateMessage $message): TaxRateEntry
    {
        $country = $this->country($message->data['country'] ?? null);
        $category = $this->category($message->data['category'] ?? null);
        $rate = TaxRatePercentage::toPpm($message->data['rate'] ?? null)
            ?? throw InvalidShopSettings::for('rate', self::ERROR . 'tax_rate');
        $validFrom = $this->validFrom($message->data['validFrom'] ?? null);

        $entry = new TaxRateEntry($country, $category, $rate, $validFrom, $message->userId, $this->clock->now());
        $this->entries->add($entry);

        $settings = $this->settings->find();
        $this->activityLog->record(OrderingActivity::taxRateAdded($settings, $entry));
        $invoiceEmail = $settings?->getInvoiceEmail();
        $this->alert->sensitiveSettingsChanged([OrderingActivity::TAX_RATE], $invoiceEmail === null || $invoiceEmail === '' ? [] : [$invoiceEmail]);

        return $entry;
    }

    /**
     * The seller's country, or for a seller in the EU another member state when a rate there is taken over from the
     * official rate check.
     */
    private function country(mixed $value): string
    {
        $home = $this->seller->getJurisdiction()->country;
        if ($value === null || $value === '' || $value === $home) {
            return $home;
        }
        if (! \is_string($value) || ! EuMemberStates::contains($value) || ! EuMemberStates::contains($home)) {
            throw InvalidShopSettings::for('country', self::ERROR . 'country');
        }

        return $value;
    }

    private function category(mixed $value): TaxCategory
    {
        $category = \is_string($value) ? TaxCategory::tryFrom($value) : null;
        if ($category === null || ! \in_array($category, SellerTaxRateSchedule::CATEGORIES, true)) {
            throw InvalidShopSettings::for('category', self::ERROR . 'tax_category');
        }

        return $category;
    }

    private function validFrom(mixed $value): \DateTimeImmutable
    {
        $date = \is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value || $date < $this->clock->now()->setTime(0, 0)) {
            throw InvalidShopSettings::for('validFrom', self::ERROR . 'tax_rate_date');
        }

        return $date;
    }
}
