<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;

/**
 * Accepts the configuration key from before the rename to Yiggle Hive until 2.0. It loads nothing itself: the bundle
 * merges its configuration into `yiggle_hive` while prepending.
 *
 * @internal
 */
final class FormWizardConfigExtension extends Extension
{
    #[\Override]
    public function load(array $configs, ContainerBuilder $container): void
    {
    }

    #[\Override]
    public function getAlias(): string
    {
        return FormWizardNames::OLD_CONFIG_ROOT;
    }
}
