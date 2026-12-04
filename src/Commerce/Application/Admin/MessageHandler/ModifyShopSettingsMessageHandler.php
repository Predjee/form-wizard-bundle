<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\MessageHandler;

use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivity;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\ModifyShopSettingsMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsAlertInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsDataMapper;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;

/**
 * Stores the shop settings, logs every changed value and alerts the invoice address when a setting where money goes
 * changed (ADR 021, *Security*). Both the old and the new invoice address get that alert, so moving it is noticed.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class ModifyShopSettingsMessageHandler
{
    /**
     * Bank account, VAT number, VAT status, the VAT number check and the address the alerts go to.
     */
    private const array SENSITIVE = ['iban', 'vatNumber', 'chargesVat', 'checkVatNumbers', 'invoiceEmail'];

    public function __construct(
        private ShopSettingsRepositoryInterface $repository,
        private ShopSettingsDataMapper $mapper,
        private CommerceActivityLogInterface $activityLog,
        private ShopSettingsAlertInterface $alert,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ModifyShopSettingsMessage $message): ShopSettings
    {
        $settings = $this->repository->find();
        if ($settings === null) {
            $settings = new ShopSettings();
            $this->repository->add($settings);
        }

        $before = $settings->values();
        $this->mapper->apply($settings, $message->data);
        $changes = self::changes($before, $settings->values());
        if ($changes === []) {
            return $settings;
        }

        $settings->touch($this->clock->now());
        $this->activityLog->record(CommerceActivity::shopSettingsModified($settings, $changes));

        $sensitive = array_values(array_intersect(self::SENSITIVE, array_keys($changes)));
        $recipients = array_values(array_unique(array_filter(
            [$before['invoiceEmail'], $settings->getInvoiceEmail()],
            static fn (mixed $email): bool => \is_string($email) && $email !== '',
        )));
        $this->alert->sensitiveSettingsChanged($sensitive, $recipients);

        return $settings;
    }

    /**
     * @param array<string, string|int|bool|null> $before
     * @param array<string, string|int|bool|null> $after
     *
     * @return array<string, array{old: string|int|bool|null, new: string|int|bool|null}>
     */
    private static function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $setting => $value) {
            if (($before[$setting] ?? null) !== $value) {
                $changes[$setting] = [
                    'old' => $before[$setting] ?? null,
                    'new' => $value,
                ];
            }
        }

        return $changes;
    }
}
