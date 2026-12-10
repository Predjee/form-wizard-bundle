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
use Yiggle\Hive\Form\Domain\FieldType\AsWizardFieldType;
use Yiggle\Hive\Form\Domain\Model\BaseWizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\Hive\Form\Infrastructure\Doctrine\WizardFormRepository;
use Yiggle\Hive\Form\Infrastructure\Symfony\DependencyInjection\Compiler\AdminMetadataKeysPass;
use Yiggle\Hive\Form\Infrastructure\Symfony\DependencyInjection\Compiler\SettingsSectionKeysPass;
use Yiggle\Hive\Ordering\Application\OrderLine\AsOrderLineSource;
use Yiggle\Hive\Ordering\Infrastructure\Symfony\OrderLineSourceKindsPass;
use Yiggle\Hive\Payment\Application\AsPaymentProvider;
use Yiggle\Hive\Shared\Application\Check\SetupCheckParameters;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;
use Yiggle\Hive\Shared\Infrastructure\Doctrine\ReplacedModelMetadataListener;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\FormWizardNamesPass;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\RegisterIntlExtensionPass;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\ResolveTargetEntitiesPass;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\SetupCheckFactsPass;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\UniqueTaggedKeysPass;
use Yiggle\Hive\Shared\Infrastructure\Symfony\DependencyInjection\FormWizardConfigExtension;
use Yiggle\Hive\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\WizardSubmissionRepository;

/**
 * Composition root: only wires. The configuration tree lives in config/definition.php, services and prepended
 * configuration per context in config/services/ and config/prepend/.
 *
 * @api registered by the host in config/bundles.php
 */
final class YiggleHiveBundle extends AbstractBundle
{
    /**
     * Aggregate roots hosts may extend with their own data.
     *
     * @internal read by config/definition.php
     */
    public const array OBJECTS = [
        'form' => [
            'interface' => WizardFormInterface::class,
            'base' => BaseWizardForm::class,
            'model' => WizardForm::class,
            'repository_interface' => WizardFormRepositoryInterface::class,
            'repository' => WizardFormRepository::class,
        ],
        'submission' => [
            'interface' => WizardSubmissionInterface::class,
            'base' => BaseWizardSubmission::class,
            'model' => WizardSubmission::class,
            'repository_interface' => WizardSubmissionRepositoryInterface::class,
            'repository' => WizardSubmissionRepository::class,
        ],
    ];

    /**
     * Load order matters: the money contexts replace aliases the core contexts register.
     */
    private const array CONTEXTS = ['shared', 'form', 'submission', 'notification', 'upload', 'processing', 'pricing', 'discount', 'tax', 'payment', 'ordering'];

    protected string $extensionAlias = 'yiggle_hive';

    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->registerExtension(new FormWizardConfigExtension());

        // Run after autoconfiguration and before Twig collects its extension services.
        $container->addCompilerPass(new RegisterIntlExtensionPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
        $container->addCompilerPass(new ResolveTargetEntitiesPass());
        // Before SetupCheckFactsPass, so the setup checks see the Messenger routing under the current names.
        $container->addCompilerPass(new FormWizardNamesPass());
        $container->addCompilerPass(new SetupCheckFactsPass());
        $container->addCompilerPass(new OrderLineSourceKindsPass());
        // After decoration, so a decorator that replaces a bundle section is the one checked.
        $container->addCompilerPass(new SettingsSectionKeysPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->addCompilerPass(new AdminMetadataKeysPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->addCompilerPass(new UniqueTaggedKeysPass([
            AsWizardFieldType::TAG => 'key',
            AsPaymentProvider::TAG => 'alias',
            AsFormKind::TAG => 'key',
            AsOptionSource::TAG => 'key',
            AsOrderLineSource::TAG => 'key',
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

        /** @var array<string, array{model: class-string, repository: string}> $objects */
        $objects = $config['objects'];
        self::loadObjects($objects, $container, $builder);
    }

    #[\Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        self::mergeOldConfiguration($builder);

        // Prepended config of bundles that load before this one (sulu_admin) reads the model parameters.
        foreach (self::OBJECTS as $name => $object) {
            $builder->setParameter(
                \sprintf('yiggle_hive.model.%s.class', $name),
                self::configuredModel($builder, $name) ?? $object['model'],
            );
        }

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
     * Configuration under the key from before the rename comes first, so the current key wins where both set an option.
     */
    private static function mergeOldConfiguration(ContainerBuilder $builder): void
    {
        // The kernel gives every registered extension an empty configuration, so only a non-empty one means the key is used.
        $oldConfigs = array_values(array_filter($builder->getExtensionConfig(FormWizardNames::OLD_CONFIG_ROOT), static fn (array $config): bool => $config !== []));
        if ($oldConfigs === []) {
            return;
        }

        foreach (array_reverse($oldConfigs) as $oldConfig) {
            $builder->prependExtensionConfig('yiggle_hive', $oldConfig);
        }

        trigger_deprecation('yiggle/hive-bundle', '0.6', 'The "%s" configuration key is deprecated, use "yiggle_hive" instead; it will be removed in 2.0.', FormWizardNames::OLD_CONFIG_ROOT);
        $builder->setParameter(SetupCheckParameters::DEPRECATED_NAMES, [FormWizardNames::OLD_CONFIG_ROOT]);
    }

    /**
     * The raw, unvalidated model class of an object; the configuration tree validates it when the extension loads.
     */
    private static function configuredModel(ContainerBuilder $builder, string $name): ?string
    {
        $model = null;
        foreach ($builder->getExtensionConfig('yiggle_hive') as $config) {
            $configured = $config['objects'][$name]['model'] ?? null;
            if (\is_string($configured)) {
                $model = $configured;
            }
        }

        return $model;
    }

    /**
     * The admin handlers listen on sulu_message_bus, which only exists in a Sulu host.
     */
    private static function resolveEnableSulu(mixed $configured, ContainerBuilder $builder): bool
    {
        /** @var array<string, class-string> $bundles */
        $bundles = $builder->getParameter('kernel.bundles');
        $suluRegistered = \in_array(SuluAdminBundle::class, $bundles, true);

        if ($configured === true && ! $suluRegistered) {
            throw new InvalidConfigurationException(\sprintf('"yiggle_hive.enable_sulu" is true but %s is not registered in config/bundles.php. Register it, or remove the option to detect Sulu automatically.', SuluAdminBundle::class));
        }

        return \is_bool($configured) ? $configured : $suluRegistered;
    }

    /**
     * @param array<string, array{model: class-string, repository: string}> $config
     */
    private static function loadObjects(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $targets = [];
        $replaced = [];
        foreach (self::OBJECTS as $name => $object) {
            $model = $config[$name]['model'];
            $builder->setParameter(\sprintf('yiggle_hive.model.%s.class', $name), $model);
            $container->services()->alias($object['repository_interface'], $config[$name]['repository']);
            $targets[$object['interface']] = $model;
            if ($model !== $object['model']) {
                $replaced[] = $object['model'];
            }
        }
        $builder->setParameter(ResolveTargetEntitiesPass::PARAMETER, $targets);

        if ($replaced !== []) {
            $container->services()
                ->set(ReplacedModelMetadataListener::class)
                ->args([$replaced])
                ->tag('doctrine.event_listener', [
                    'event' => 'loadClassMetadata',
                ]);
        }
    }
}
