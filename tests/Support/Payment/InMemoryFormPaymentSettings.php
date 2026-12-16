<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Payment;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsStoreInterface;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

final class InMemoryFormPaymentSettings implements FormPaymentSettingsStoreInterface
{
    /**
     * @var \WeakMap<FormInterface, PaymentSettings>
     */
    private \WeakMap $settings;

    public function __construct()
    {
        $this->settings = new \WeakMap();
    }

    /**
     * Shorthand for tests: stores the settings and returns the repository.
     */
    public static function with(FormInterface $form, PaymentSettings $settings): self
    {
        $repository = new self();
        $repository->save($form, $settings);

        return $repository;
    }

    #[\Override]
    public function settingsFor(FormInterface $form): PaymentSettings
    {
        return $this->settings[$form] ?? new PaymentSettings();
    }

    #[\Override]
    public function anySendsInvoices(): bool
    {
        foreach ($this->settings as $settings) {
            if ($settings->getInvoiceMode() === InvoiceMode::OnPayment && $settings->getPaymentMode() === PaymentMode::Online) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function anyHasOwnCustomersAbroad(): bool
    {
        foreach ($this->settings as $settings) {
            if ($settings->getSalesRegion() === SalesRegion::Abroad) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function anyHasOwnBusinessBuyers(): bool
    {
        foreach ($this->settings as $settings) {
            if ($settings->getBuyers()?->includesBusinesses() === true) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function discountCodeCurrency(): ?string
    {
        $currencies = [];
        foreach ($this->settings as $settings) {
            if ($settings->isDiscountCodesEnabled()) {
                $currencies[$settings->getCurrency()] = true;
            }
        }

        return \count($currencies) === 1 ? array_key_first($currencies) : null;
    }

    #[\Override]
    public function save(FormInterface $form, PaymentSettings $settings): void
    {
        $this->settings[$form] = $settings;
    }
}
