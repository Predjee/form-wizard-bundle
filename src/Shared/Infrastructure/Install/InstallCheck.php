<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Install;

use Yiggle\Hive\Shared\Application\Check\SetupCheckInterface;

/**
 * The route imports and Stimulus controllers that yiggle:hive:install sets up are in place.
 *
 * @internal
 */
final readonly class InstallCheck implements SetupCheckInterface
{
    public function __construct(
        private HostInstaller $installer,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        return [$this->installer->routes(install: false), $this->installer->controllers(install: false)];
    }
}
