<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Compat;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Shared\Application\Check\CheckResult;
use Yiggle\Hive\Shared\Application\Check\SetupCheckInterface;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;

/**
 * The host configuration no longer uses the names from before the rename to Yiggle Hive.
 *
 * @internal
 */
final readonly class DeprecatedNamesCheck implements SetupCheckInterface
{
    private const string LABEL = 'Names from before Yiggle Hive';

    /**
     * @param list<string> $deprecatedNames
     */
    public function __construct(
        #[Autowire(param: SetupCheckParameters::DEPRECATED_NAMES)]
        private array $deprecatedNames,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        if ($this->deprecatedNames === []) {
            return [CheckResult::ok(self::LABEL, 'The configuration uses the current names.')];
        }

        return array_map(
            static fn (string $oldName): CheckResult => CheckResult::warning(self::LABEL, \sprintf(
                '"%s" is deprecated and stops working in 2.0; rename it to "%s" (see UPGRADE.md).',
                $oldName,
                FormWizardNames::newId($oldName) ?? 'yiggle_hive',
            )),
            $this->deprecatedNames,
        );
    }
}
