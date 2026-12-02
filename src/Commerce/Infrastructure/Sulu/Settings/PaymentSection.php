<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentProviderValuesProvider;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Whether visitors pay, how much, in which currency and through which provider.
 *
 * @internal
 */
final readonly class PaymentSection implements SecuredFormSettingsSectionInterface
{
    private const string CURRENCY = '/^[A-Z]{3}$/D';

    private const array CURRENCIES = ['EUR', 'USD', 'GBP', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN'];

    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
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
        return 'commerce.payment';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['paymentMode', 'fixedAmount', 'paymentProvider', 'currency', 'showReceipt'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::PAYMENT;
    }

    #[\Override]
    public function position(): int
    {
        return 100;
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

        $section->title('yiggle_form_wizard.commerce.payment.title')
            ->help('yiggle_form_wizard.commerce.payment.info');
        $section->singleSelect('paymentMode', 'yiggle_form_wizard.commerce.payment.visitors')->required()->colspan(4)
            ->defaultValue(PaymentMode::None->value)
            ->choices([
                PaymentMode::None->value => 'yiggle_form_wizard.commerce.payment.do_not_pay',
                PaymentMode::Required->value => 'yiggle_form_wizard.commerce.payment.pay',
            ]);
        $section->number('fixedAmount', 'yiggle_form_wizard.commerce.payment.amount')->colspan(4)
            ->visibleIf($paying)
            ->help('yiggle_form_wizard.commerce.payment.amount_info');
        $section->singleSelect('paymentProvider', 'yiggle_form_wizard.commerce.payment.provider')->colspan(4)
            ->visibleIf($paying)
            ->choicesFrom(PaymentProviderValuesProvider::class);
        $section->singleSelect('currency', 'yiggle_form_wizard.commerce.currency')->colspan(4)
            ->visibleIf($paying)
            ->defaultValue(self::CURRENCIES[0])
            ->choices(array_combine(self::CURRENCIES, self::CURRENCIES));
        $section->checkbox('showReceipt', 'yiggle_form_wizard.commerce.show_receipt')->colspan(8)
            ->help('yiggle_form_wizard.commerce.show_receipt_info');
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        $settings = $this->settings->settingsFor($form);

        return [
            'paymentMode' => $settings->getPaymentMode()->value,
            'paymentProvider' => $settings->getPaymentProvider(),
            'currency' => $settings->getCurrency(),
            'fixedAmount' => $settings->getFixedAmount(),
            'showReceipt' => $settings->getShowReceipt(),
        ];
    }

    /**
     * Missing and invalid mode, currency and receipt flag keep what is stored, so a partial save does not reset the
     * payment setup. Provider and fixed amount follow the payload, as the admin always sends them.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $current = $this->settings->settingsFor($form);
        $mode = \is_string($payload['paymentMode'] ?? null) ? PaymentMode::tryFrom($payload['paymentMode']) : null;
        $currency = $payload['currency'] ?? null;
        $provider = $payload['paymentProvider'] ?? null;
        $fixedAmount = $payload['fixedAmount'] ?? null;
        $showReceipt = $payload['showReceipt'] ?? null;

        try {
            $settings = $current
                ->withPaymentMode($mode ?? $current->getPaymentMode())
                ->withPaymentProvider(\is_string($provider) ? $provider : null)
                ->withCurrency(\is_string($currency) && preg_match(self::CURRENCY, $currency) === 1 ? $currency : $current->getCurrency())
                ->withFixedAmount(\is_scalar($fixedAmount) ? (string) $fixedAmount : null)
                ->withShowReceipt(\is_bool($showReceipt) ? $showReceipt : $current->getShowReceipt());
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidWizardDefinition($exception->getMessage(), 0, $exception);
        }

        $this->settings->save($form, $settings);
    }
}
