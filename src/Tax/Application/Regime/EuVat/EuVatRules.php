<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tax\Application\Regime\EuVat;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Yiggle\Hive\Shared\Domain\Country\EuMemberStates;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxDecision;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Application\TaxRates;

/**
 * The EU VAT rules for one price; the regime has already taken out what is exempt everywhere. What is sold decides
 * the place of supply:
 * - admission and goods collected: the seller's country for everyone, never reverse charged;
 * - another service: the seller's country for consumers; a business abroad with a valid VAT number in the EU is
 *   reverse charged, a business outside the EU pays none;
 * - goods sent and digital services: an EU business with a valid VAT number is reverse charged, an EU consumer
 *   abroad pays their country's rate when the seller is above the EU threshold and the seller's below it; outside the
 *   EU goods sent are an export at 0%, and something digital carries the seller's VAT unless the seller is registered
 *   in the customer's country, which then charges its own rate to consumers and businesses alike;
 * - an event attended online: the same, but an EU consumer abroad always pays their country's rate, as no threshold
 *   applies to it, and a customer outside the EU the seller's.
 *
 * @internal
 */
final readonly class EuVatRules
{
    public function __construct(
        private TaxRates $rates = new TaxRates(),
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function decide(EuVatQuestion $question): TaxDecision
    {
        $seller = $question->sellerCountry;
        if ($question->category === TaxCategory::Exempt) {
            return $this->decision($question, 0, $seller, TaxScheme::Exempt);
        }

        $customer = $this->customerCountry($question);
        if ($customer === $seller) {
            return $this->atRateOf($seller, $question, TaxScheme::Origin);
        }
        $customerInEu = EuMemberStates::contains($customer) && EuMemberStates::contains($seller);
        $validBusiness = $question->business && $question->validVatNumber;

        return match ($question->supplyKind) {
            SupplyKind::Admission, SupplyKind::GoodsCollected => $this->atRateOf($seller, $question, TaxScheme::Origin),
            SupplyKind::Service => match (true) {
                ! $question->business => $this->atRateOf($seller, $question, TaxScheme::Origin),
                ! $customerInEu => $this->decision($question, 0, $customer, TaxScheme::ZeroRated),
                $validBusiness => $this->decision($question, 0, $customer, TaxScheme::ReverseCharge),
                default => $this->atRateOf($seller, $question, TaxScheme::Origin),
            },
            SupplyKind::GoodsSent, SupplyKind::Digital, SupplyKind::VirtualEvent => match (true) {
                ! $customerInEu => $this->outsideEu($customer, $question),
                $validBusiness => $this->decision($question, 0, $customer, TaxScheme::ReverseCharge),
                $question->supplyKind !== SupplyKind::VirtualEvent && ! $question->sellerAboveEuThreshold => $this->atRateOf($seller, $question, TaxScheme::Origin),
                default => $this->atRateOf($customer, $question, TaxScheme::Destination)
                    ?? $this->fallBackToSeller($customer, $question),
            },
        };
    }

    private function customerCountry(EuVatQuestion $question): string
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
     * @return ($scheme is TaxScheme::Origin ? TaxDecision : TaxDecision|null)
     */
    private function atRateOf(string $country, EuVatQuestion $question, TaxScheme $scheme): ?TaxDecision
    {
        if ($question->category === TaxCategory::Zero) {
            return $this->decision($question, 0, $country, $scheme);
        }

        $rate = $this->rates->rateFor($country, $question->category, $question->date);
        if ($rate !== null) {
            return $this->decision($question, $rate->ratePpm, $country, $scheme);
        }
        if ($scheme !== TaxScheme::Origin) {
            return null;
        }

        // An error, not a warning: the seller's own rate is missing, so every price at this category is undercharged.
        $this->logger->error('No {category} VAT rate for the seller\'s country {country} on {date}; 0% applies.', [
            'category' => $question->category->value,
            'country' => $country,
            'date' => $question->date->format('Y-m-d'),
        ]);

        return $this->decision($question, 0, $country, $scheme);
    }

    /**
     * Goods sent leave the EU at 0%; the form only knows a billing country, which proves no place of consumption, so
     * the rest carries the seller's VAT unless the seller is registered in the customer's country and it taxes what is
     * sold. VAT numbers outside the EU cannot be checked, so a business there pays it as a consumer does.
     */
    private function outsideEu(string $customer, EuVatQuestion $question): TaxDecision
    {
        $registered = \in_array($question->supplyKind, SupplyKind::taxedWhereRegisteredOutsideEu(), true)
            && \in_array($customer, $question->sellerRegisteredOutsideEu, true);
        if (! $registered) {
            return $question->supplyKind === SupplyKind::GoodsSent
                ? $this->decision($question, 0, $customer, TaxScheme::ZeroRated)
                : $this->atRateOf($question->sellerCountry, $question, TaxScheme::Origin);
        }

        $decision = $this->atRateOf($customer, $question, TaxScheme::Destination);
        if ($decision !== null) {
            return $decision;
        }

        // An error: the seller owes this country's VAT, so every such sale is undercharged.
        $this->logger->error('No {category} VAT rate for {country} on {date}, where the seller is registered; 0% applies.', [
            'category' => $question->category->value,
            'country' => $customer,
            'date' => $question->date->format('Y-m-d'),
        ]);

        return $this->decision($question, 0, $customer, TaxScheme::ZeroRated);
    }

    private function fallBackToSeller(string $customer, EuVatQuestion $question): TaxDecision
    {
        $this->logger->warning('No {category} VAT rate for {country} on {date}; the seller\'s VAT rate applies.', [
            'category' => $question->category->value,
            'country' => $customer,
            'date' => $question->date->format('Y-m-d'),
        ]);

        return $this->atRateOf($question->sellerCountry, $question, TaxScheme::Origin);
    }

    private function decision(EuVatQuestion $question, int $ratePpm, string $country, TaxScheme $scheme): TaxDecision
    {
        return new TaxDecision($question->category, $ratePpm, TaxJurisdiction::country($country), $scheme, $question->supplyKind, EuVatRegime::TAX_NAME);
    }
}
