<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivity;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\RemoveTaxRateMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\InvalidShopSettings;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsAlertInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\TaxRateNotFound;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\TaxRateEntryRepositoryInterface;

/**
 * Removes an administrator's rate before it takes effect; once in force it stays, so what applied stays known
 * (ADR 021).
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class RemoveTaxRateMessageHandler
{
    public function __construct(
        private TaxRateEntryRepositoryInterface $entries,
        private ShopSettingsRepositoryInterface $settings,
        private CommerceActivityLogInterface $activityLog,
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
            throw InvalidShopSettings::for('id', 'yiggle_form_wizard.commerce.shop_settings.errors.tax_rate_in_force');
        }

        $this->entries->remove($entry);

        $settings = $this->settings->find();
        $this->activityLog->record(CommerceActivity::taxRateRemoved($settings, $entry));
        $invoiceEmail = $settings?->getInvoiceEmail();
        $this->alert->sensitiveSettingsChanged([CommerceActivity::TAX_RATE], $invoiceEmail === null || $invoiceEmail === '' ? [] : [$invoiceEmail]);
    }
}
