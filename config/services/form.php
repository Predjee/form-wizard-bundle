<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\AdminConditionParser;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormPageCacheInvalidatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormReferencesInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormStatusListColumn;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormStructureSynchronizer;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormTrashInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverview;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewBlockInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormWarnings;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsAccessInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\StepFieldRemoverInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormListColumnInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormListColumns;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Application\Kind\AsFormKind;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\AsOptionSource;
use Yiggle\FormWizardBundle\Form\Application\Pricing\NoTaxRatePercentages;
use Yiggle\FormWizardBundle\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine\DoctrineStepFieldRemover;
use Yiggle\FormWizardBundle\Form\Infrastructure\Maker\MakeWizardFieldType;
use Yiggle\FormWizardBundle\Form\Infrastructure\Maker\MakeWizardFormKind;
use Yiggle\FormWizardBundle\Form\Infrastructure\Maker\MakeWizardOptionSource;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\SuluFormActivityLog;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormCreatedActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormModifiedActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormRemovedActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormRestoredActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\FormLocaleValuesProvider;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Cache\SuluFormPageCacheInvalidator;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Content\WizardResourceLoader;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Content\WizardSelectionPropertyResolver;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\AdminLists;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Reference\WizardFormReferences;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Search\AdminFormIndexListener;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Search\AdminFormReindexProvider;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Security\FormAccessControlProvider;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Security\SuluFormAccess;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SuluFormSettingsAccess;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Trash\SuluFormTrash;

/*
 * Form context: form definitions, steps, fields and field types.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{enable_sulu: bool, admin: array{form_editor: string}, limits: array{max_repeatable_rows: int}} $config */
    $config = $builder->getParameter('yiggle_form_wizard.config');
    $builder->setParameter('yiggle_form_wizard.limits.max_repeatable_rows', $config['limits']['max_repeatable_rows']);
    $builder->setParameter('yiggle_form_wizard.admin.form_editor', $config['admin']['form_editor']);

    // The 0.5 name is a class_alias kept until 2.0; Symfony matches attributes by the name written in the class.
    foreach ([AsWizardFieldType::class, 'Yiggle\\FormWizardBundle\\Form\\Application\\FieldType\\AsWizardFieldType'] as $attributeName) {
        $builder->registerAttributeForAutoconfiguration(
            $attributeName,
            static function (ChildDefinition $definition, AsWizardFieldType $attribute): void {
                $definition->addTag(AsWizardFieldType::TAG, [
                    'key' => $attribute->key,
                ]);
            }
        );
    }

    $builder->registerAttributeForAutoconfiguration(
        AsFormKind::class,
        static function (ChildDefinition $definition, AsFormKind $attribute): void {
            $definition->addTag(AsFormKind::TAG, [
                'key' => $attribute->key,
            ]);
        }
    );

    $builder->registerAttributeForAutoconfiguration(
        AsOptionSource::class,
        static function (ChildDefinition $definition, AsOptionSource $attribute): void {
            $definition->addTag(AsOptionSource::TAG, [
                'key' => $attribute->key,
            ]);
        }
    );

    // Explicit, as the interface lives in an excluded directory where its attributes are never read; this also tags
    // a host's own sections (ADR 016).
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
    $services->load('Yiggle\\FormWizardBundle\\Form\\', '../../src/Form/')
        ->exclude([
            __DIR__ . '/../../src/Form/Application/Admin/',
            __DIR__ . '/../../src/Form/Application/FieldType/AsWizardFieldType.php',
            __DIR__ . '/../../src/Form/Infrastructure/Maker/',
            __DIR__ . '/../../src/Form/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Form/Infrastructure/Symfony/DependencyInjection/',
            __DIR__ . '/../../src/Form/UserInterface/Admin/Resource/',
            __DIR__ . '/../../src/Form/UserInterface/Controller/Admin/',
        ]);

    // Commerce replaces this alias with its price calculator.
    $services->alias(PriceCalculatorInterface::class, NullPriceCalculator::class);
    $services->alias(TaxRatePercentagesInterface::class, NoTaxRatePercentages::class);
    $services->alias(ConditionEvaluatorInterface::class, ConditionEvaluator::class);

    if ($config['enable_sulu']) {
        $services->load('Yiggle\\FormWizardBundle\\Form\\Infrastructure\\Sulu\\', '../../src/Form/Infrastructure/Sulu/')
            ->exclude(__DIR__ . '/../../src/Form/Infrastructure/Sulu/Search/');

        if ($builder->hasExtension('sulu_search')) {
            $services->set(AdminFormReindexProvider::class)
                ->arg('$formClass', param('yiggle_form_wizard.model.form.class'))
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
            'Yiggle\\FormWizardBundle\\Form\\UserInterface\\Controller\\Admin\\',
            '../../src/Form/UserInterface/Controller/Admin/'
        );
        // The admin use case lives with its input DTOs, which the context service set excludes.
        $services->set(FormSettingsSections::class);
        $services->set(FormOverview::class);
        $services->set(FormWarnings::class);
        $services->set(WizardFormListColumns::class);
        $services->set(FormStatusListColumn::class);
        $services->set(AdminConditionParser::class);
        $services->set(FormStructureSynchronizer::class);
        $services->set(WizardFormAggregateUpdater::class);
        // Ports of the admin use case, implemented on Sulu's activity log, trash and references (ADR 004).
        $services->alias(FormActivityLogInterface::class, SuluFormActivityLog::class);
        $services->alias(FormTrashInterface::class, SuluFormTrash::class);
        $services->alias(FormPageCacheInvalidatorInterface::class, SuluFormPageCacheInvalidator::class);
        $services->get(SuluFormPageCacheInvalidator::class)
            ->arg('$cacheManager', service('sulu_http_cache.cache_manager')->nullOnInvalid());
        $services->alias(FormReferencesInterface::class, WizardFormReferences::class);
        $services->alias(FormSettingsAccessInterface::class, SuluFormSettingsAccess::class);
        // Per-form permissions on Sulu's object permissions, off until a form gets permissions of its own (ADR 006).
        $services->alias(FormAccessInterface::class, SuluFormAccess::class);
        $services->get(FormAccessControlProvider::class)
            ->tag('sulu.access_control');
        $services->alias(StepFieldRemoverInterface::class, DoctrineStepFieldRemover::class);
        // Admin writes are messages on Sulu's bus, which only exists with Sulu.
        $services->load(
            'Yiggle\\FormWizardBundle\\Form\\Application\\Admin\\MessageHandler\\',
            '../../src/Form/Application/Admin/MessageHandler/'
        );

        // The forms list controller reads its field descriptors here instead of from Sulu's XML lists.
        $services->alias('yiggle_form_wizard.admin.lists', AdminLists::class);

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
