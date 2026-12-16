<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\MessageHandler;

use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Yiggle\Hive\Ordering\Application\Admin\Message\ModifyShopSettingsMessage;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivity;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivityLogInterface;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsAlertInterface;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsDataMapper;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsSummaries;
use Yiggle\Hive\Ordering\Domain\Event\BusinessDetailsCompletedEvent;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;

/**
 * Stores the shop settings, logs every changed value and alerts the invoice address when a setting where money goes
 * changed. Both the old and the new invoice address get that alert, so moving it is noticed. Completing the business
 * details is announced, so the invoices missed while one was lacking are issued.
 *
 * @internal
 */
#[AsMessageHandler(bus: 'sulu_message_bus')]
final readonly class ModifyShopSettingsMessageHandler
{
    /**
     * Bank account, VAT number, VAT status, the VAT number check, the EU threshold, VAT registrations outside the EU and the address the alerts go to.
     */
    private const array SENSITIVE = ['iban', 'taxNumber', 'chargesTax', 'checkVatNumbers', 'aboveEuThreshold', 'vatRegistrationsOutsideEu', 'invoiceEmail'];

    public function __construct(
        private ShopSettingsRepositoryInterface $repository,
        private ShopSettingsDataMapper $mapper,
        private OrderingActivityLogInterface $activityLog,
        private ShopSettingsAlertInterface $alert,
        private ClockInterface $clock,
        private EventDispatcherInterface $events,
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
        $wasComplete = ShopSettingsSummaries::missingDetails($settings) === [];
        $this->mapper->apply($settings, $message->data);
        $changes = self::changes($before, $settings->values());
        if ($changes === []) {
            return $settings;
        }

        $settings->touch($this->clock->now());
        $this->activityLog->record(OrderingActivity::shopSettingsModified($settings, $changes));

        $sensitive = array_values(array_intersect(self::SENSITIVE, array_keys($changes)));
        $recipients = array_values(array_unique(array_filter(
            [$before['invoiceEmail'], $settings->getInvoiceEmail()],
            static fn (mixed $email): bool => \is_string($email) && $email !== '',
        )));
        $this->alert->sensitiveSettingsChanged($sensitive, $recipients);
        if (! $wasComplete && ShopSettingsSummaries::missingDetails($settings) === []) {
            $this->events->dispatch(new BusinessDetailsCompletedEvent());
        }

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
