<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Whether visitors can enter a discount code, with a link to the codes.
 *
 * @internal
 */
final readonly class DiscountCodesSection implements SecuredFormSettingsSectionInterface, FormSettingsSummaryInterface
{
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
        return 'commerce.discount_codes';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['discountCodesEnabled'];
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::PAYMENT;
    }

    #[\Override]
    public function position(): int
    {
        return 300;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('yiggle_form_wizard.commerce.discount_codes.title')
            ->help('yiggle_form_wizard.commerce.discount_codes.section_info')
            ->collapsed();
        $section->checkbox('discountCodesEnabled', 'yiggle_form_wizard.commerce.discount_codes_enabled')->colspan(8);
        $section->field('discountCodesLink', 'fw_view_link')->colspan(4)
            ->param('view', CommerceAdminKeys::DISCOUNT_LIST_VIEW)
            ->param('label', 'yiggle_form_wizard.commerce.discount_codes.manage');
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'discountCodesEnabled' => $this->settings->settingsFor($form)->isDiscountCodesEnabled(),
        ];
    }

    #[\Override]
    public function summary(WizardFormInterface $form): SettingsSummary
    {
        return new SettingsSummary('yiggle_form_wizard.commerce.discount_codes.summary', [
            'enabled' => $this->settings->settingsFor($form)->isDiscountCodesEnabled() ? 'yes' : 'no',
        ]);
    }

    /**
     * A missing flag keeps what is stored.
     */
    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        $enabled = $payload['discountCodesEnabled'] ?? null;
        if (! \is_bool($enabled)) {
            return;
        }

        try {
            $this->settings->save($form, $this->settings->settingsFor($form)->withDiscountCodesEnabled($enabled));
        } catch (\InvalidArgumentException $exception) {
            throw new InvalidWizardDefinition($exception->getMessage(), 0, $exception);
        }
    }
}
