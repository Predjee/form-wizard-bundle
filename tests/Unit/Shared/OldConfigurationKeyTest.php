<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Shared\Infrastructure\Compat\DeprecatedNamesCheck;
use Yiggle\Hive\YiggleHiveBundle;

/**
 * Configuration under `yiggle_form_wizard` is merged into `yiggle_hive` until 2.0.
 */
final class OldConfigurationKeyTest extends TestCase
{
    public function testTheOldKeyIsMergedBeforeTheCurrentOneAndReportedOnce(): void
    {
        $builder = $this->builder();
        $builder->loadFromExtension('yiggle_form_wizard', [
            'retention' => [
                'months' => 12,
            ],
        ]);
        $builder->loadFromExtension('yiggle_form_wizard', [
            'retention' => [
                'months' => 18,
            ],
        ]);
        $builder->loadFromExtension('yiggle_hive', [
            'retention' => [
                'months' => 24,
            ],
        ]);

        $deprecations = $this->prepend($builder);

        $months = array_values(array_filter(array_map(
            static fn (array $config): mixed => $config['retention']['months'] ?? null,
            $builder->getExtensionConfig('yiggle_hive'),
        )));
        self::assertSame([12, 18, 24], $months);
        self::assertSame([
            'Since yiggle/hive-bundle 0.6: The "yiggle_form_wizard" configuration key is deprecated, use "yiggle_hive" instead; it will be removed in 2.0.',
        ], $deprecations);
        self::assertSame(['yiggle_form_wizard'], $builder->getParameter(SetupCheckParameters::DEPRECATED_NAMES));
    }

    public function testTheCurrentKeyAloneReportsNothing(): void
    {
        $builder = $this->builder();
        $builder->loadFromExtension('yiggle_hive', []);

        self::assertSame([], $this->prepend($builder));
        self::assertFalse($builder->hasParameter(SetupCheckParameters::DEPRECATED_NAMES));
    }

    public function testTheEmptyConfigurationTheKernelGivesEveryExtensionReportsNothing(): void
    {
        $builder = $this->builder();
        $builder->loadFromExtension('yiggle_form_wizard', []);
        $builder->loadFromExtension('yiggle_hive', []);

        self::assertSame([], $this->prepend($builder));
        self::assertFalse($builder->hasParameter(SetupCheckParameters::DEPRECATED_NAMES));
    }

    public function testTheSetupCheckWarnsPerOldName(): void
    {
        $results = new DeprecatedNamesCheck(['yiggle_form_wizard', 'yiggle_form_wizard.setup_check'])->check();

        self::assertCount(2, $results);
        self::assertStringContainsString('rename it to "yiggle_hive"', $results[0]->message);
        self::assertStringContainsString('rename it to "yiggle_hive.setup_check"', $results[1]->message);
    }

    private function builder(): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.debug', false);
        $builder->setParameter('kernel.environment', 'prod');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', \dirname(__DIR__, 3));
        $builder->setParameter('kernel.bundles', []);
        new YiggleHiveBundle()->build($builder);
        $extension = new YiggleHiveBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $builder->registerExtension($extension);

        return $builder;
    }

    /**
     * @return list<string> the deprecations triggered
     */
    private function prepend(ContainerBuilder $builder): array
    {
        $extension = $builder->getExtension('yiggle_hive');
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $extension->prepend($builder);
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }
}
