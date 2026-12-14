<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Sulu\Settings;

use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsChoiceCard;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Payment\Application\FormCharges;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsStoreInterface;
use Yiggle\Hive\Payment\Infrastructure\Sulu\PaymentProviderValuesProvider;

/**
 * How much a form costs, how visitors pay it, in which currency and through which provider.
 *
 * @internal
 */
final readonly class PaymentSection implements SecuredFormSettingsSectionInterface
{
    private const string CURRENCY = '/^[A-Z]{3}$/D';

    private const array CURRENCIES = ['EUR', 'USD', 'GBP', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN'];

    public function __construct(
        private FormPaymentSettingsStoreInterface $settings,
        private FormCharges $charges,
        private PaymentProviderRegistryInterface $providers,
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
        $section->title('yiggle_hive.commerce.payment.title')
            ->help('yiggle_hive.commerce.payment.info');
        // Only a help text: the sentence a free form shows instead of the payment questions.
        $section->field('costsNothing', 'hive_view_link')
            ->visibleIf(PaymentConditions::FREE)
            ->help('yiggle_hive.commerce.payment.costs_nothing');
        $section->singleSelect('paymentMode', 'yiggle_hive.commerce.payment.how')->required()
            ->visibleIf(PaymentConditions::COSTS_MONEY)
            ->defaultValue(PaymentSettings::defaultFor(array_keys($this->providers->enabled()))->getPaymentMode()->value)
            ->cards([
                PaymentMode::Offline->value => new SettingsChoiceCard('yiggle_hive.commerce.payment.offline', 'yiggle_hive.commerce.payment.offline_info', 'banknote'),
                PaymentMode::Online->value => new SettingsChoiceCard('yiggle_hive.commerce.payment.online', 'yiggle_hive.commerce.payment.online_info', 'card'),
            ]);
        $section->number('fixedAmount', 'yiggle_hive.commerce.payment.amount')->colspan(4)
            ->help('yiggle_hive.commerce.payment.amount_info');
        $section->singleSelect('paymentProvider', 'yiggle_hive.commerce.payment.provider')->colspan(4)
            ->visibleIf(PaymentConditions::ONLINE)
            ->choicesFrom(PaymentProviderValuesProvider::class);
        $section->singleSelect('currency', 'yiggle_hive.commerce.currency')->colspan(4)
            ->visibleIf(PaymentConditions::COSTS_MONEY)
            ->defaultValue(self::CURRENCIES[0])
            ->choices(array_combine(self::CURRENCIES, self::CURRENCIES));
        $section->switch('showReceipt', 'yiggle_hive.commerce.show_receipt')->colspan(8)
            ->visibleIf(PaymentConditions::COSTS_MONEY);
    }

    #[\Override]
    public function read(FormInterface $form): array
    {
        $settings = $this->settings->settingsFor($form);

        return [
            'pricedFields' => $this->charges->pricedBesidesFixedAmount($form),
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
    public function write(FormInterface $form, array $payload): void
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
            throw new InvalidFormDefinition($exception->getMessage(), 0, $exception);
        }

        $this->settings->save($form, $settings);
    }
}
