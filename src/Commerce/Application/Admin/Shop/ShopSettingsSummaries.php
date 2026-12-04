<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop;

use Psr\Clock\ClockInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;

/**
 * The sentence each collapsed section of the shop settings shows (ADR 017), and which business details an invoice
 * still lacks.
 *
 * @internal
 */
final readonly class ShopSettingsSummaries
{
    public const string BUSINESS = 'business';

    public const string VAT = 'vat';

    public const string INVOICES = 'invoices';

    public const array SECTIONS = [self::BUSINESS, self::VAT, self::INVOICES];

    private const string KEY = 'yiggle_form_wizard.commerce.shop_settings.';

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, SettingsSummary> by section
     */
    public function of(ShopSettings $settings, string $locale): array
    {
        $missing = self::missingDetails($settings);

        return [
            self::BUSINESS => new SettingsSummary(self::KEY . 'business.summary', [
                'missing' => \count($missing),
                'company' => $settings->getCompanyName() ?? '',
                'city' => $settings->getCity() ?? '',
            ]),
            self::VAT => new SettingsSummary(self::KEY . 'vat.summary', [
                'charges' => $settings->chargesVat() ? 'yes' : 'no',
                'country' => \Locale::getDisplayRegion('-' . $settings->getCountry(), $locale),
            ]),
            self::INVOICES => new SettingsSummary(self::KEY . 'invoices.summary', [
                'number' => $settings->getInvoiceNumberFormat()->format(1, $this->clock->now()),
            ]),
        ];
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
        if ($settings->chargesVat()) {
            $required[] = 'vatNumber';
        }

        return array_values(array_filter($required, static fn (string $setting): bool => $values[$setting] === null));
    }
}
