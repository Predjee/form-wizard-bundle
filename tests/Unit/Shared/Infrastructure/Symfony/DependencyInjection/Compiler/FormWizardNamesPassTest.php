<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Shared\Infrastructure\Symfony\DependencyInjection\Compiler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\FormWizardNamesPass;

/**
 * FW-997b: service ids, parameters and tags from before the rename to Yiggle Hive keep working until 2.0.
 */
final class FormWizardNamesPassTest extends TestCase
{
    public function testAnOldServiceIdIsADeprecatedAlias(): void
    {
        $container = new ContainerBuilder();
        $container->register('yiggle_hive.uri_signer', \stdClass::class);

        $this->process($container);

        $alias = $container->getAlias('yiggle_form_wizard.uri_signer');
        self::assertSame('yiggle_hive.uri_signer', (string) $alias);
        self::assertTrue($alias->isDeprecated());
    }

    public function testAnOldParameterHasTheCurrentValueAndIsDeprecated(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('yiggle_hive.retention.months', 24);

        $this->process($container);

        self::assertSame(24, $container->getParameter('yiggle_form_wizard.retention.months'));
        $parameters = $container->getParameterBag();
        self::assertInstanceOf(ParameterBag::class, $parameters);
        self::assertArrayHasKey('yiggle_form_wizard.retention.months', $parameters->allDeprecated());
    }

    public function testServicesWithAnOldTagGetTheCurrentTagAndTheOldTagIsReportedOnce(): void
    {
        $container = new ContainerBuilder();
        $container->register('acme.first', \stdClass::class)->addTag('yiggle_form_wizard.field_type_handler', [
            'key' => 'first',
        ]);
        $container->register('acme.second', \stdClass::class)->addTag('yiggle_form_wizard.field_type_handler', [
            'key' => 'second',
        ]);

        $deprecations = $this->process($container);

        self::assertSame([
            'acme.first' => [[
                'key' => 'first',
            ]],
            'acme.second' => [[
                'key' => 'second',
            ]],
        ], $container->findTaggedServiceIds('yiggle_hive.field_type_handler'));
        self::assertSame([
            'Since yiggle/hive-bundle 0.6: The "yiggle_form_wizard.field_type_handler" service tag is deprecated, use "yiggle_hive.field_type_handler" instead; it will be removed in 2.0.',
        ], $deprecations);
        self::assertSame(['yiggle_form_wizard.field_type_handler'], $container->getParameter(SetupCheckParameters::DEPRECATED_NAMES));
    }

    public function testAServiceWithBothTagsKeepsItsCurrentTag(): void
    {
        $container = new ContainerBuilder();
        $container->register('acme.handler', \stdClass::class)
            ->addTag('yiggle_hive.field_type_handler', [
                'key' => 'current',
            ])
            ->addTag('yiggle_form_wizard.field_type_handler', [
                'key' => 'old',
            ]);

        $this->process($container);

        self::assertSame([[
            'key' => 'current',
        ]], $container->getDefinition('acme.handler')->getTag('yiggle_hive.field_type_handler'));
    }

    public function testAHostOnTheCurrentNamesHasNothingToReport(): void
    {
        $container = new ContainerBuilder();

        self::assertSame([], $this->process($container));
        self::assertSame([], $container->getParameter(SetupCheckParameters::DEPRECATED_NAMES));
    }

    /**
     * @return list<string> the deprecations triggered
     */
    private function process(ContainerBuilder $container): array
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            new FormWizardNamesPass()->process($container);
        } finally {
            restore_error_handler();
        }

        return $deprecations;
    }
}
