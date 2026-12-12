<?php

declare(strict_types=1);

namespace Yiggle\Hive;

use Sulu\Bundle\AdminBundle\SuluAdminBundle;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Yiggle\Hive\Form\Application\Kind\AsFormKind;
use Yiggle\Hive\Form\Application\OptionSource\AsOptionSource;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Infrastructure\Symfony\DependencyInjection\Compiler\AdminMetadataKeysPass;
use Yiggle\Hive\Form\Infrastructure\Symfony\DependencyInjection\Compiler\SettingsSectionKeysPass;
use Yiggle\Hive\Ordering\Application\OrderLine\AsOrderLineSource;
use Yiggle\Hive\Ordering\Infrastructure\Symfony\OrderLineSourceKindsPass;
use Yiggle\Hive\Payment\Application\AsPaymentProvider;
use Yiggle\Hive\Pricing\Domain\FieldType\FieldPriceInterface;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\RegisterIntlExtensionPass;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\SetupCheckFactsPass;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\UniqueTaggedKeysPass;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsitePartPass;
use Yiggle\Hive\Tax\Application\Regime\AsTaxRegime;

/**
 * Composition root: only wires. The configuration tree lives in config/definition.php, services and prepended
 * configuration per context in config/services/ and config/prepend/.
 *
 * @api registered by the host in config/bundles.php
 */
final class YiggleHiveBundle extends AbstractBundle
{
    /**
     * Load order matters: the money contexts replace aliases the core contexts register.
     */
    private const array CONTEXTS = ['shared', 'form', 'submission', 'notification', 'upload', 'processing', 'pricing', 'discount', 'tax', 'payment', 'ordering'];

    protected string $extensionAlias = 'yiggle_hive';

    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Run after autoconfiguration and before Twig collects its extension services.
        $container->addCompilerPass(new RegisterIntlExtensionPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
        $container->addCompilerPass(new SetupCheckFactsPass());
        $container->addCompilerPass(new OrderLineSourceKindsPass());
        $container->addCompilerPass(new WebsitePartPass());
        // After decoration, so a decorator that replaces a bundle section is the one checked.
        $container->addCompilerPass(new SettingsSectionKeysPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->addCompilerPass(new AdminMetadataKeysPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->addCompilerPass(new UniqueTaggedKeysPass([
            AsFieldType::TAG => 'key',
            FieldPriceInterface::FIELD_PRICE_TAG => 'key',
            AsPaymentProvider::TAG => 'alias',
            AsFormKind::TAG => 'key',
            AsOptionSource::TAG => 'key',
            AsOrderLineSource::TAG => 'key',
            AsTaxRegime::TAG => 'alias',
        ]));
    }

    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * @param array<string, mixed> $config
     */
    #[\Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $config['enable_sulu'] = self::resolveEnableSulu($config['enable_sulu'] ?? null, $builder);

        // The context service files read their options from this parameter.
        $builder->setParameter('yiggle_hive.config', $config);

        foreach (self::CONTEXTS as $context) {
            $container->import('../config/services/' . $context . '.php');
        }
    }

    #[\Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // Not every context prepends configuration of other bundles.
        foreach (glob(\dirname(__DIR__) . '/config/prepend/*.php') ?: [] as $file) {
            $container->import($file);
        }
    }

    #[\Override]
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    /**
     * The admin handlers listen on sulu_message_bus, which only exists in a Sulu host.
     */
    private static function resolveEnableSulu(mixed $configured, ContainerBuilder $builder): bool
    {
        $bundles = $builder->getParameter('kernel.bundles');
        $suluRegistered = \is_array($bundles) && \in_array(SuluAdminBundle::class, $bundles, true);

        if ($configured === true && ! $suluRegistered) {
            throw new InvalidConfigurationException(\sprintf('"yiggle_hive.enable_sulu" is true but %s is not registered in config/bundles.php. Register it, or remove the option to detect Sulu automatically.', SuluAdminBundle::class));
        }

        return \is_bool($configured) ? $configured : $suluRegistered;
    }
}
