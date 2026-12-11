<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Shop;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;

/**
 * The sentence the shop settings index shows for each section, and which business details an invoice
 * still lacks.
 *
 * @internal
 */
final readonly class ShopSettingsSummaries
{
    public const string BUSINESS = 'business';

    public const string TAX = 'tax';

    public const string INVOICES = 'invoices';

    public const array SECTIONS = [self::BUSINESS, self::TAX, self::INVOICES];

    private const string KEY = 'yiggle_hive.commerce.shop_settings.';

    public function __construct(
        private ClockInterface $clock,
        #[Autowire(param: 'yiggle_hive.commerce.invoices.enabled')]
        private bool $invoices,
    ) {
    }

    /**
     * @return array<string, SettingsSummary> by section
     */
    public function of(ShopSettings $settings, string $locale): array
    {
        $seller = implode(', ', array_filter(
            [trim($settings->getCompanyName() ?? ''), trim($settings->getCity() ?? '')],
            static fn (string $part): bool => $part !== '',
        ));
        $summaries = [
            self::BUSINESS => new SettingsSummary(self::KEY . 'business.summary', [
                'missing' => $this->invoices ? \count(self::missingDetails($settings)) : 0,
                'filled' => $seller === '' ? 'no' : 'yes',
                'seller' => $seller,
            ]),
            self::TAX => new SettingsSummary(self::KEY . 'tax.summary', [
                'charges' => $settings->chargesTax() ? 'yes' : 'no',
                'country' => \Locale::getDisplayRegion('-' . $settings->getCountry(), $locale),
            ]),
        ];
        if ($this->invoices) {
            $summaries[self::INVOICES] = new SettingsSummary(self::KEY . 'invoices.summary', [
                'number' => $settings->getInvoiceNumberFormat()->format(1, $this->clock->now()),
            ]);
        }

        return $summaries;
    }

    /**
     * Details an invoice needs that are not filled in yet; a VAT number only while the seller charges VAT.
     *
     * @return list<string> setting names
     */
    public static function missingDetails(ShopSettings $settings): array
    {
        $values = $settings->values();
        $required = ['companyName', 'address', 'postalCode', 'city', 'iban', 'invoiceEmail'];
        if ($settings->chargesTax()) {
            $required[] = 'taxNumber';
        }

        return array_values(array_filter($required, static fn (string $setting): bool => $values[$setting] === null));
    }
}
