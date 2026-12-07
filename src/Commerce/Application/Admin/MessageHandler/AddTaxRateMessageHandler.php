<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\Admin\MessageHandler;

use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\Hive\Commerce\Application\Admin\CommerceActivity;
use Yiggle\Hive\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\Hive\Commerce\Application\Admin\Message\AddTaxRateMessage;
use Yiggle\Hive\Commerce\Application\Admin\Shop\InvalidShopSettings;
use Yiggle\Hive\Commerce\Application\Admin\Shop\SellerTaxRateSchedule;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSettingsAlertInterface;
use Yiggle\Hive\Commerce\Application\Tax\SellerTaxProfileInterface;
use Yiggle\Hive\Commerce\Application\Tax\TaxRates;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\TaxRateEntryRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Shop\TaxRatePercentage;
use Yiggle\Hive\Form\Domain\Vat\TaxCategory;

/**
 * Adds a rate for the seller's country (ADR 021). A start date in the past would rewrite what applied then, so the
 * earliest start is today; a category the country has no rate for cannot get one.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class AddTaxRateMessageHandler
{
    private const string ERROR = 'yiggle_form_wizard.commerce.shop_settings.errors.';

    public function __construct(
        private TaxRateEntryRepositoryInterface $entries,
        private TaxRates $rates,
        private SellerTaxProfileInterface $seller,
        private ShopSettingsRepositoryInterface $settings,
        private CommerceActivityLogInterface $activityLog,
        private ShopSettingsAlertInterface $alert,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws InvalidShopSettings
     */
    public function __invoke(AddTaxRateMessage $message): TaxRateEntry
    {
        $country = $this->seller->getCountry();
        $category = $this->category($message->data['category'] ?? null, $country);
        $rate = TaxRatePercentage::toBasisPoints($message->data['rate'] ?? null)
            ?? throw InvalidShopSettings::for('rate', self::ERROR . 'tax_rate');
        $validFrom = $this->validFrom($message->data['validFrom'] ?? null);

        $entry = new TaxRateEntry($country, $category, $rate, $validFrom, $message->userId, $this->clock->now());
        $this->entries->add($entry);

        $settings = $this->settings->find();
        $this->activityLog->record(CommerceActivity::taxRateAdded($settings, $entry));
        $invoiceEmail = $settings?->getInvoiceEmail();
        $this->alert->sensitiveSettingsChanged([CommerceActivity::TAX_RATE], $invoiceEmail === null || $invoiceEmail === '' ? [] : [$invoiceEmail]);

        return $entry;
    }

    private function category(mixed $value, string $country): TaxCategory
    {
        $category = \is_string($value) ? TaxCategory::tryFrom($value) : null;
        if ($category === null
            || ! \in_array($category, SellerTaxRateSchedule::CATEGORIES, true)
            || $this->rates->schedule($country, $category) === []) {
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
