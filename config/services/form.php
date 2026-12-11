<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Application\Admin\AdminConditionParser;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormActivityLogInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAggregateUpdater;
use Yiggle\Hive\Form\Application\Admin\FormListColumnInterface;
use Yiggle\Hive\Form\Application\Admin\FormListColumns;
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
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\Kind\AsFormKind;
use Yiggle\Hive\Form\Application\OptionSource\AsOptionSource;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Application\Pricing\NoTaxRatePercentages;
use Yiggle\Hive\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypePart;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Form\Infrastructure\Doctrine\DoctrineStepFieldRemover;
use Yiggle\Hive\Form\Infrastructure\Doctrine\FormRepository;
use Yiggle\Hive\Form\Infrastructure\Maker\MakeFieldType;
use Yiggle\Hive\Form\Infrastructure\Maker\MakeFormKind;
use Yiggle\Hive\Form\Infrastructure\Maker\MakeOptionSource;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\FormCreatedActivityEvent;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\FormModifiedActivityEvent;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\FormRemovedActivityEvent;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\FormRestoredActivityEvent;
use Yiggle\Hive\Form\Infrastructure\Sulu\Activity\SuluFormActivityLog;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\FormLocaleValuesProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\PlaceUnitValuesProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Admin\RenderVariantProviderValuesProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Cache\SuluFormPageCacheInvalidator;
use Yiggle\Hive\Form\Infrastructure\Sulu\Content\FormResourceLoader;
use Yiggle\Hive\Form\Infrastructure\Sulu\Content\FormSelectionPropertyResolver;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\AdminLists;
use Yiggle\Hive\Form\Infrastructure\Sulu\Reference\FormReferences;
use Yiggle\Hive\Form\Infrastructure\Sulu\Search\AdminFormIndexListener;
use Yiggle\Hive\Form\Infrastructure\Sulu\Search\AdminFormReindexProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Security\FormAccessControlProvider;
use Yiggle\Hive\Form\Infrastructure\Sulu\Security\SuluFormAccess;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SuluFormSettingsAccess;
use Yiggle\Hive\Form\Infrastructure\Sulu\Trash\SuluFormTrash;
use Yiggle\Hive\Form\UserInterface\Admin\List\FormList;

/*
 * Form context: form definitions, steps, fields and field types.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /** @var array{enable_sulu: bool, limits: array{max_repeatable_rows: int}} $config */
    $config = $builder->getParameter('yiggle_hive.config');
    $builder->setParameter('yiggle_hive.limits.max_repeatable_rows', $config['limits']['max_repeatable_rows']);

    // One tag per part the class implements, so other contexts add parts under a key without the core knowing them.
    $builder->registerAttributeForAutoconfiguration(
        AsFieldType::class,
        static function (ChildDefinition $definition, AsFieldType $attribute, \Reflector $class): void {
            if (! $class instanceof \ReflectionClass) {
                return;
            }

            foreach ($class->getInterfaces() as $interface) {
                foreach ($interface->getAttributes(FieldTypePart::class) as $part) {
                    $tag = $part->newInstance()->tag;
                    if (! $definition->hasTag($tag)) {
                        $definition->addTag($tag, [
                            'key' => $attribute->key,
                        ]);
                        $definition->addTag(AsFieldType::PART_TAG, [
                            'part' => AsFieldType::partId($tag, $attribute->key),
                        ]);
                    }
                }
            }
        }
    );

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
    $builder->registerForAutoconfiguration(FormListColumnInterface::class)
        ->addTag(FormListColumnInterface::TAG);

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // The admin use case, the Sulu parts and the maker have their own registration.
    $services->load('Yiggle\\Hive\\Form\\', '../../src/Form/')
        ->exclude([
            __DIR__ . '/../../src/Form/Application/Admin/',
            __DIR__ . '/../../src/Form/Application/FieldType/AsFieldType.php',
            __DIR__ . '/../../src/Form/Infrastructure/Maker/',
            __DIR__ . '/../../src/Form/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Form/Infrastructure/Symfony/DependencyInjection/',
            __DIR__ . '/../../src/Form/UserInterface/Admin/List/',
            __DIR__ . '/../../src/Form/UserInterface/Admin/Resource/',
            __DIR__ . '/../../src/Form/UserInterface/Controller/Admin/',
        ]);

    // The money contexts replace these aliases.
    $services->alias(PriceCalculatorInterface::class, NullPriceCalculator::class);
    $services->alias(FormPaymentProfileInterface::class, NoPaymentProfile::class);
    $services->alias(TaxRatePercentagesInterface::class, NoTaxRatePercentages::class);
    $services->alias(ConditionEvaluatorInterface::class, ConditionEvaluator::class);
    $services->alias(FormRepositoryInterface::class, FormRepository::class);

    if ($config['enable_sulu']) {
        $services->load('Yiggle\\Hive\\Form\\Infrastructure\\Sulu\\', '../../src/Form/Infrastructure/Sulu/')
            ->exclude(__DIR__ . '/../../src/Form/Infrastructure/Sulu/Search/');

        if ($builder->hasExtension('sulu_search')) {
            $services->set(AdminFormReindexProvider::class)
                ->tag('cmsig_seal.reindex_provider');

            $listener = $services->set(AdminFormIndexListener::class)
                ->arg('$messageBus', service('sulu_message_bus'));
            foreach ([
                FormCreatedActivityEvent::class,
                FormModifiedActivityEvent::class,
                FormRemovedActivityEvent::class,
                FormRestoredActivityEvent::class,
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
        $services->set(FormListColumns::class);
        $services->set(FormList::class);
        $services->set(FormStatusListColumn::class);
        $services->set(AdminConditionParser::class);
        $services->set(FormStructureRules::class);
        $services->set(FormStructureSynchronizer::class);
        $services->set(FormAggregateUpdater::class);
        // Ports of the admin use case, implemented on Sulu's activity log, trash and references.
        $services->alias(FormActivityLogInterface::class, SuluFormActivityLog::class);
        $services->alias(FormTrashInterface::class, SuluFormTrash::class);
        $services->alias(FormPageCacheInvalidatorInterface::class, SuluFormPageCacheInvalidator::class);
        $services->get(SuluFormPageCacheInvalidator::class)
            ->arg('$cacheManager', service('sulu_http_cache.cache_manager')->nullOnInvalid());
        $services->alias(FormReferencesInterface::class, FormReferences::class);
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
        $services->get(PlaceUnitValuesProvider::class)->public();

        $services->get(FormSelectionPropertyResolver::class)
            ->tag('sulu.property_resolver', [
                'type' => 'single_hive_form_selection',
            ]);
        $services->get(FormResourceLoader::class)
            ->tag('sulu.resource_loader', [
                'alias' => FormAdminKeys::RESOURCE_KEY,
            ]);
    }

    if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
        $container->services()->set(MakeFieldType::class)->tag('maker.command');
        $container->services()->set(MakeFormKind::class)->tag('maker.command');
        $container->services()->set(MakeOptionSource::class)->tag('maker.command');
    }
};
