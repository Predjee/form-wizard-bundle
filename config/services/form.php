<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Application\Admin\AdminConditionParser;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormPageCacheInvalidatorInterface;
use Yiggle\Hive\Form\Application\Admin\FormReferencesInterface;
use Yiggle\Hive\Form\Application\Admin\FormStatusListColumn;
use Yiggle\Hive\Form\Application\Admin\FormStructureRules;
use Yiggle\Hive\Form\Application\Admin\FormStructureSynchronizer;
use Yiggle\Hive\Form\Application\Admin\FormTrashInterface;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverview;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewBlockInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormWarnings;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsAccessInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSchema;
use Yiggle\Hive\Form\Application\Admin\StepFieldRemoverInterface;
use Yiggle\Hive\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\Hive\Form\Application\Admin\WizardFormListColumnInterface;
use Yiggle\Hive\Form\Application\Admin\WizardFormListColumns;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\Kind\AsFormKind;
use Yiggle\Hive\Form\Application\OptionSource\AsOptionSource;
use Yiggle\Hive\Form\Application\Pricing\NoTaxRatePercentages;
use Yiggle\Hive\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsWizardFieldType;
use Yiggle\Hive\Form\Infrastructure\Doctrine\DoctrineStepFieldRemover;
use Yiggle\Hive\Form\Infrastructure\Maker\MakeWizardFieldType;
use Yiggle\Hive\Form\Infrastructure\Maker\MakeWizardFormKind;
use Yiggle\Hive\Form\Infrastructure\Maker\MakeWizardOptionSource;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\SuluFormActivityLog;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\WizardFormCreatedActivityEvent;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\WizardFormModifiedActivityEvent;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\WizardFormRemovedActivityEvent;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\WizardFormRestoredActivityEvent;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\FormLocaleValuesProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Cache\SuluFormPageCacheInvalidator;
use Yiggle\Hive\Form\Infrastructure\Sulu\Content\WizardResourceLoader;
use Yiggle\Hive\Form\Infrastructure\Sulu\Content\WizardSelectionPropertyResolver;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\AdminLists;
use Yiggle\Hive\Form\Infrastructure\Sulu\Reference\WizardFormReferences;
use Yiggle\Hive\Form\Infrastructure\Sulu\Search\AdminFormIndexListener;
use Yiggle\Hive\Form\Infrastructure\Sulu\Search\AdminFormReindexProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Security\FormAccessControlProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Security\SuluFormAccess;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SuluFormSettingsAccess;
use Yiggle\Hive\Form\Infrastructure\Sulu\Trash\SuluFormTrash;
use Yiggle\Hive\Form\UserInterface\Admin\List\FormList;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;

/*
 * Form context: form definitions, steps, fields and field types.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{enable_sulu: bool, admin: array{form_editor: string}, limits: array{max_repeatable_rows: int}} $config */
    $config = $builder->getParameter('yiggle_hive.config');
    $builder->setParameter('yiggle_hive.limits.max_repeatable_rows', $config['limits']['max_repeatable_rows']);
    $builder->setParameter('yiggle_hive.admin.form_editor', $config['admin']['form_editor']);

    // Symfony matches attributes by the name written in the host class, so the old names are registered as well.
    foreach (FormWizardNames::withOldNames(AsWizardFieldType::class) as $attributeName) {
        $builder->registerAttributeForAutoconfiguration(
            $attributeName,
            static function (ChildDefinition $definition, AsWizardFieldType $attribute): void {
                $definition->addTag(AsWizardFieldType::TAG, [
                    'key' => $attribute->key,
                ]);
            }
        );
    }

    foreach (FormWizardNames::withOldNames(AsFormKind::class) as $attributeName) {
        $builder->registerAttributeForAutoconfiguration(
            $attributeName,
            static function (ChildDefinition $definition, AsFormKind $attribute): void {
                $definition->addTag(AsFormKind::TAG, [
                    'key' => $attribute->key,
                ]);
            }
        );
    }

    foreach (FormWizardNames::withOldNames(AsOptionSource::class) as $attributeName) {
        $builder->registerAttributeForAutoconfiguration(
            $attributeName,
            static function (ChildDefinition $definition, AsOptionSource $attribute): void {
                $definition->addTag(AsOptionSource::TAG, [
                    'key' => $attribute->key,
                ]);
            }
        );
    }

    // Explicit, as the interface lives in an excluded directory where its attributes are never read; this also tags
    // a host's own sections.
    $builder->registerForAutoconfiguration(FormSettingsSectionInterface::class)
        ->addTag(FormSettingsSectionInterface::TAG);
    $builder->registerForAutoconfiguration(FormOverviewBlockInterface::class)
        ->addTag(FormOverviewBlockInterface::TAG);
    $builder->registerForAutoconfiguration(FormOverviewWarningsInterface::class)
        ->addTag(FormOverviewWarningsInterface::TAG);
    $builder->registerForAutoconfiguration(AdminListInterface::class)
        ->addTag(AdminListInterface::TAG);
    $builder->registerForAutoconfiguration(AdminFormInterface::class)
        ->addTag(AdminFormInterface::TAG);
    $builder->registerForAutoconfiguration(WizardFormListColumnInterface::class)
        ->addTag(WizardFormListColumnInterface::TAG);

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // The admin use case, the Sulu parts and the maker have their own registration.
    $services->load('Yiggle\\Hive\\Form\\', '../../src/Form/')
        ->exclude([
            __DIR__ . '/../../src/Form/Application/Admin/',
            __DIR__ . '/../../src/Form/Application/FieldType/AsWizardFieldType.php',
            __DIR__ . '/../../src/Form/Infrastructure/Maker/',
            __DIR__ . '/../../src/Form/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Form/Infrastructure/Symfony/DependencyInjection/',
            __DIR__ . '/../../src/Form/UserInterface/Admin/List/',
            __DIR__ . '/../../src/Form/UserInterface/Admin/Resource/',
            __DIR__ . '/../../src/Form/UserInterface/Controller/Admin/',
        ]);

    // Commerce replaces this alias with its price calculator.
    $services->alias(PriceCalculatorInterface::class, NullPriceCalculator::class);
    $services->alias(TaxRatePercentagesInterface::class, NoTaxRatePercentages::class);
    $services->alias(ConditionEvaluatorInterface::class, ConditionEvaluator::class);

    if ($config['enable_sulu']) {
        $services->load('Yiggle\\Hive\\Form\\Infrastructure\\Sulu\\', '../../src/Form/Infrastructure/Sulu/')
            ->exclude(__DIR__ . '/../../src/Form/Infrastructure/Sulu/Search/');

        if ($builder->hasExtension('sulu_search')) {
            $services->set(AdminFormReindexProvider::class)
                ->arg('$formClass', param('yiggle_hive.model.form.class'))
                ->tag('cmsig_seal.reindex_provider');

            $listener = $services->set(AdminFormIndexListener::class)
                ->arg('$messageBus', service('sulu_message_bus'));
            foreach ([
                WizardFormCreatedActivityEvent::class,
                WizardFormModifiedActivityEvent::class,
                WizardFormRemovedActivityEvent::class,
                WizardFormRestoredActivityEvent::class,
            ] as $event) {
                $listener->tag('kernel.event_listener', [
                    'event' => $event,
                ]);
            }
        }
        $services->load(
            'Yiggle\\Hive\\Form\\UserInterface\\Controller\\Admin\\',
            '../../src/Form/UserInterface/Controller/Admin/'
        );
        // The admin use case lives with its input DTOs, which the context service set excludes.
        $services->set(FormSettingsSections::class);
        $services->set(SettingsSchema::class);
        $services->set(FormOverview::class);
        $services->set(FormWarnings::class);
        $services->set(WizardFormListColumns::class);
        $services->set(FormList::class);
        $services->set(FormStatusListColumn::class);
        $services->set(AdminConditionParser::class);
        $services->set(FormStructureRules::class);
        $services->set(FormStructureSynchronizer::class);
        $services->set(WizardFormAggregateUpdater::class);
        // Ports of the admin use case, implemented on Sulu's activity log, trash and references.
        $services->alias(FormActivityLogInterface::class, SuluFormActivityLog::class);
        $services->alias(FormTrashInterface::class, SuluFormTrash::class);
        $services->alias(FormPageCacheInvalidatorInterface::class, SuluFormPageCacheInvalidator::class);
        $services->get(SuluFormPageCacheInvalidator::class)
            ->arg('$cacheManager', service('sulu_http_cache.cache_manager')->nullOnInvalid());
        $services->alias(FormReferencesInterface::class, WizardFormReferences::class);
        $services->alias(FormSettingsAccessInterface::class, SuluFormSettingsAccess::class);
        // Per-form permissions on Sulu's object permissions, off until a form gets permissions of its own.
        $services->alias(FormAccessInterface::class, SuluFormAccess::class);
        $services->get(FormAccessControlProvider::class)
            ->tag('sulu.access_control');
        $services->alias(StepFieldRemoverInterface::class, DoctrineStepFieldRemover::class);
        // Admin writes are messages on Sulu's bus, which only exists with Sulu.
        $services->load(
            'Yiggle\\Hive\\Form\\Application\\Admin\\MessageHandler\\',
            '../../src/Form/Application/Admin/MessageHandler/'
        );

        // The forms list controller reads its field descriptors here instead of from Sulu's XML lists.
        $services->alias('yiggle_hive.admin.lists', AdminLists::class);

        $services->get(RenderVariantProviderValuesProvider::class)->public();
        $services->get(FormLocaleValuesProvider::class)->public();

        $services->get(WizardSelectionPropertyResolver::class)
            ->tag('sulu.property_resolver', [
                'type' => 'single_wizard_selection',
            ]);
        $services->get(WizardResourceLoader::class)
            ->tag('sulu.resource_loader', [
                'alias' => FormAdminKeys::RESOURCE_KEY,
            ]);
    }

    if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
        $container->services()->set(MakeWizardFieldType::class)->tag('maker.command');
        $container->services()->set(MakeWizardFormKind::class)->tag('maker.command');
        $container->services()->set(MakeWizardOptionSource::class)->tag('maker.command');
    }
};
