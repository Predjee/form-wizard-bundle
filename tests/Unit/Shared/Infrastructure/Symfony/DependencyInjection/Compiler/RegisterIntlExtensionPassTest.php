<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared\Infrastructure\Symfony\DependencyInjection\Compiler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\RegisterIntlExtensionPass;

final class RegisterIntlExtensionPassTest extends TestCase
{
    public function testStandaloneContainerGetsCurrencyFilter(): void
    {
        $container = new ContainerBuilder();
        new RegisterIntlExtensionPass()->process($container);
        $definition = $container->getDefinition('yiggle_form_wizard.twig.intl');
        self::assertSame(IntlExtension::class, $definition->getClass());
        self::assertTrue($definition->hasTag('twig.extension'));
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new IntlExtension());
        self::assertNotNull($twig->getFilter('format_currency'));
    }

    public function testExistingTaggedExtensionIsReusedRegardlessOfServiceName(): void
    {
        $container = new ContainerBuilder();
        $container->register('host.intl', IntlExtension::class)->addTag('twig.extension');
        new RegisterIntlExtensionPass()->process($container);
        self::assertFalse($container->hasDefinition('yiggle_form_wizard.twig.intl'));
        self::assertCount(1, $container->findTaggedServiceIds('twig.extension'));
    }

    public function testParameterizedHostClassIsRecognized(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('host.intl_class', IntlExtension::class);
        $container->register('host.intl', '%host.intl_class%')->addTag('twig.extension');
        new RegisterIntlExtensionPass()->process($container);
        self::assertFalse($container->hasDefinition('yiggle_form_wizard.twig.intl'));
    }
}
