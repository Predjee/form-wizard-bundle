<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Sulu\Admin;

use Sulu\Bundle\AdminBundle\Admin\Admin;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Notification\Application\Mail\Template\MailVariableBuilder;

/**
 * What the mail and webhook fields of the admin offer: the general variables of the *Insert data* picker, whether
 * a webhook can listen to refunds, and what each field type answers.
 *
 * @internal
 */
#[AutoconfigureTag('sulu.admin')]
final class NotificationAdmin extends Admin
{
    public const string CONFIG_KEY = 'yiggle_hive_notification';

    public function __construct(
        private readonly MailVariableBuilder $mailVariables,
        private readonly FormPaymentProfileInterface $payments,
        private readonly ConditionFieldTypes $fieldTypes,
    ) {
    }

    /**
     * @return array{generalMailVariables: list<string>, refundsAvailable: bool, fieldTypes: array<string, array<string, mixed>>}
     */
    #[\Override]
    public function getConfig(): array
    {
        return [
            'generalMailVariables' => $this->mailVariables->generalVariableNames(),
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
