<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Sulu\Settings;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsSummaries;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentConditions;

/**
 * "Send an invoice?" on the Payment tab. It cannot be turned on while the business details an invoice needs are
 * incomplete; the editor gets the reason and a link to the shop settings instead, or whom to ask without access to them.
 *
 * @internal
 */
final readonly class InvoiceSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
    private const string PREFIX = 'yiggle_hive.commerce.invoices.';

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
        private ShopSettingsRepositoryInterface $shopSettings,
        private ?SecurityCheckerInterface $securityChecker = null,
    ) {
    }

    #[\Override]
    public function securityContext(): string
    {
        return PaymentAdminKeys::SECURITY_CONTEXT;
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
        $paying = PaymentConditions::ONLINE;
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
            ->visibleIf($paying . ' && invoicesBlocked == true && shopSettingsOpen == true')
            ->help(self::PREFIX . 'blocked')
            ->param('view', OrderingAdminKeys::SHOP_SETTINGS_VIEW)
            ->param('label', self::PREFIX . 'complete_details');
        // Without a view the link renders nothing, so only its help says whom to ask.
        $section->field('invoicesBlockedNote', 'fw_view_link')->colspan(6)
            ->visibleIf($paying . ' && invoicesBlocked == true && shopSettingsOpen == false')
            ->help(self::PREFIX . 'blocked_ask');
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'invoiceMode' => $this->settings->settingsFor($form)->getInvoiceMode()->value,
            'invoicesBlocked' => $this->blocked(),
            'shopSettingsOpen' => $this->securityChecker?->hasPermission(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::VIEW) ?? true,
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
