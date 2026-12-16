<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;

/**
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class NotificationAdmin extends Admin
{
    public const string CONFIG_KEY = 'yiggle_hive_notification';

    public function __construct(
        private readonly FormPaymentProfileInterface $payments,
        private readonly ConditionFieldTypes $fieldTypes,
    ) {
    }

    /**
     * @return array{refundsAvailable: bool, fieldTypes: array<string, array<string, mixed>>}
     */
    #[\Override]
    public function getConfig(): array
    {
        return [
            'refundsAvailable' => $this->payments->offersPayments(),
            'fieldTypes' => $this->fieldTypes->all(),
        ];
    }

    #[\Override]
    public function getConfigKey(): string
    {
        return self::CONFIG_KEY;
    }
}
