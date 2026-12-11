<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Check;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Shared\Application\Check\CheckResult;
use Yiggle\Hive\Shared\Application\Check\SetupCheckInterface;

/**
 * The money contexts are off by default; a site whose forms took payments before must switch them on, or its forms
 * stop charging. Reads the tables, because the core may not know the money contexts.
 *
 * @internal
 */
final readonly class MoneyOffCheck implements SetupCheckInterface
{
    private const string LABEL = 'Payments';

    public function __construct(
        private Connection $connection,
        #[Autowire(param: 'yiggle_hive.commerce.enabled')]
        private bool $commerceEnabled,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        if ($this->commerceEnabled) {
            return [CheckResult::ok(self::LABEL, 'Payments are switched on (commerce.enabled).')];
        }

        try {
            $forms = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM hive_form_payment_settings WHERE payment_mode = 'online'");
            $orders = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM hive_orders');
        } catch (DbalException) {
            return [CheckResult::skipped(self::LABEL, 'Payments are switched off; no payment data found.')];
        }

        if ($forms === 0 && $orders === 0) {
            return [CheckResult::ok(self::LABEL, 'Payments are switched off and no form took payments.')];
        }

        return [CheckResult::error(self::LABEL, \sprintf(
            'Payments are switched off, but %d form(s) ask for online payment and %d order(s) exist: those forms no longer charge. Set yiggle_hive.commerce.enabled: true.',
            $forms,
            $orders,
        ))];
    }
}
