<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Tax;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxDecision;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxScheme;

/**
 * The default tax rules (ADR 019, ADR 021). In order: a seller without VAT or an exempt price is exempt; the seller's
 * own country is domestic; a customer outside the EU pays no VAT; a business with a valid VAT number in another EU
 * country is reverse charged; any other customer in another EU country pays that country's rate.
 *
 * @internal
 */
final readonly class TaxRateResolver implements TaxRateResolverInterface
{
    private const array EU = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    public function __construct(
        private TaxRates $rates = new TaxRates(),
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    #[\Override]
    public function decide(TaxQuestion $question): TaxDecision
    {
        $seller = $question->sellerCountry;
        if (! $question->sellerChargesVat || $question->category === TaxCategory::Exempt) {
            return new TaxDecision($question->category, 0, $seller, TaxScheme::Exempt);
        }

        $customer = $this->customerCountry($question);
        if ($customer === $seller) {
            return $this->atRateOf($seller, $question, TaxScheme::Domestic);
        }
        if (! \in_array($customer, self::EU, true) || ! \in_array($seller, self::EU, true)) {
            return new TaxDecision($question->category, 0, $customer, TaxScheme::OutsideEu);
        }
        if ($question->business && $question->validVatNumber) {
            return new TaxDecision($question->category, 0, $customer, TaxScheme::ReverseCharge);
        }

        return $this->atRateOf($customer, $question, TaxScheme::OtherEuCountry)
            ?? $this->fallBackToSeller($customer, $question);
    }

    private function customerCountry(TaxQuestion $question): string
    {
        $country = $question->customerCountry;
        if ($country === null) {
            return $question->sellerCountry;
        }
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            $this->logger->warning('Unknown customer country {country}; the seller\'s VAT rate applies.', [
                'country' => $country,
            ]);

            return $question->sellerCountry;
        }

        return $country;
    }

    /**
     * @return ($scheme is TaxScheme::Domestic ? TaxDecision : TaxDecision|null)
     */
    private function atRateOf(string $country, TaxQuestion $question, TaxScheme $scheme): ?TaxDecision
    {
        if ($question->category === TaxCategory::Zero) {
            return new TaxDecision(TaxCategory::Zero, 0, $country, $scheme);
        }

        $rate = $this->rates->rateFor($country, $question->category, $question->date);
        if ($rate !== null) {
            return new TaxDecision($question->category, $rate->rateBasisPoints, $country, $scheme);
        }
        if ($scheme !== TaxScheme::Domestic) {
            return null;
        }

        // An error, not a warning: the seller's own rate is missing, so every price at this category is undercharged.
        $this->logger->error('No {category} VAT rate for the seller\'s country {country} on {date}; 0% applies.', [
            'category' => $question->category->value,
            'country' => $country,
            'date' => $question->date->format('Y-m-d'),
        ]);

        return new TaxDecision($question->category, 0, $country, $scheme);
    }

    private function fallBackToSeller(string $customer, TaxQuestion $question): TaxDecision
    {
        $this->logger->warning('No {category} VAT rate for {country} on {date}; the seller\'s VAT rate applies.', [
            'category' => $question->category->value,
            'country' => $customer,
            'date' => $question->date->format('Y-m-d'),
        ]);

        return $this->atRateOf($question->sellerCountry, $question, TaxScheme::Domestic);
    }
}
