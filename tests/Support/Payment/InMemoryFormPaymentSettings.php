<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Payment;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;

final class InMemoryFormPaymentSettings implements FormPaymentSettingsRepositoryInterface
{
    /**
     * @var \WeakMap<WizardFormInterface, PaymentSettings>
     */
    private \WeakMap $settings;

    public function __construct()
    {
        $this->settings = new \WeakMap();
    }

    /**
     * Shorthand for tests: stores the settings and returns the repository.
     */
    public static function with(WizardFormInterface $form, PaymentSettings $settings): self
    {
        $repository = new self();
        $repository->save($form, $settings);

        return $repository;
    }

    #[\Override]
    public function settingsFor(WizardFormInterface $form): PaymentSettings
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
    public function anySellsAcrossBorders(): bool
    {
        foreach ($this->settings as $settings) {
            if (\in_array($settings->getSupplyKind(), SupplyKind::followingTheThreshold(), true)) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function anySellsWhereRegisteredOutsideEu(): bool
    {
        foreach ($this->settings as $settings) {
            if ($settings->getSalesRegion() === SalesRegion::EuropeanUnion
                && \in_array($settings->getSupplyKind(), SupplyKind::taxedWhereRegisteredOutsideEu(), true)) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function save(WizardFormInterface $form, PaymentSettings $settings): void
    {
        $this->settings[$form] = $settings;
    }
}
