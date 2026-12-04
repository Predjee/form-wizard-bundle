<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsSummaries;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * "Send an invoice?" on the Payment tab. It cannot be turned on while the business details an invoice needs are
 * incomplete; the editor gets the reason and a link to the shop settings instead.
 *
 * @internal
 */
final readonly class InvoiceSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string PREFIX = 'yiggle_form_wizard.commerce.invoices.';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
        private ShopSettingsRepositoryInterface $shopSettings,
    ) {
    }

    #[\Override]
    public function securityContext(): string
    {
        return CommerceAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public static function key(): string
    {
        return 'commerce.invoices';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['invoiceMode'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::PAYMENT;
    }

    #[\Override]
    public function position(): int
    {
        return 160;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $paying = 'paymentMode != "' . PaymentMode::None->value . '"';
        $section->title(self::PREFIX . 'title')
            ->help(self::PREFIX . 'info');
        $section->singleSelect('invoiceMode', self::PREFIX . 'send')->required()->colspan(6)
            ->visibleIf($paying)
            ->disabledIf('invoicesBlocked == true')
            ->defaultValue(InvoiceMode::Off->value)
            ->choices([
                InvoiceMode::Off->value => self::PREFIX . 'send_off',
                InvoiceMode::OnPayment->value => self::PREFIX . 'send_on_payment',
            ]);
        $section->field('invoicesBlockedLink', 'fw_view_link')->colspan(6)
            ->visibleIf($paying . ' && invoicesBlocked == true')
            ->help(self::PREFIX . 'blocked')
            ->param('view', CommerceAdminKeys::SHOP_SETTINGS_VIEW)
            ->param('label', self::PREFIX . 'complete_details');
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'invoiceMode' => $this->settings->settingsFor($form)->getInvoiceMode()->value,
            'invoicesBlocked' => $this->blocked(),
        ];
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        return new SettingsSummary(self::PREFIX . 'summary', [
            'mode' => $this->settings->settingsFor($form)->getInvoiceMode()->value,
        ]);
    }

    /**
     * A missing or unknown answer keeps what is stored. Turning invoices on needs complete business details; a form
     * that already sends them keeps doing so, so its other payment settings can still be saved.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $mode = \is_string($payload['invoiceMode'] ?? null) ? InvoiceMode::tryFrom($payload['invoiceMode']) : null;
        $current = $this->settings->settingsFor($form);
        if ($mode === null || $mode === $current->getInvoiceMode()) {
            return;
        }
        if ($mode === InvoiceMode::OnPayment && $this->blocked()) {
            throw InvalidWizardDefinition::forSetting('invoiceMode', self::PREFIX . 'blocked');
        }

        $this->settings->save($form, $current->withInvoiceMode($mode));
    }

    private function blocked(): bool
    {
        $shop = $this->shopSettings->find();

        return $shop === null || ShopSettingsSummaries::missingDetails($shop) !== [];
    }
}
