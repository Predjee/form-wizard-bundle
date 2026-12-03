<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadataLoaderInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SchemaMetadataProvider;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;

/**
 * Serves every form settings tab (`fw_form_<tab>`) from the available settings sections (ADR 016). Sulu asks its
 * loaders in priority order and takes the first answer, so this one runs before the XML loader and an XML file
 * with the same key is never read.
 *
 * @internal
 */
#[AutoconfigureTag('sulu_admin.form_metadata_loader', [
    'priority' => 64,
])]
final readonly class SettingsFormMetadataLoader implements FormMetadataLoaderInterface
{
    public function __construct(
        private FormSettingsSections $sections,
        private SettingsMetadataFactory $factory,
        #[Autowire(service: 'sulu_admin.schema_metadata_provider')]
        private SchemaMetadataProvider $schema,
    ) {
    }

    #[\Override]
    public function getMetadata(string $key, string $locale, array $metadataOptions = []): ?FormMetadata
    {
        $tab = FormSettingsTab::fromFormKey($key);
        $sections = $tab === null ? [] : $this->sections->forTab($tab);
        if ($sections === []) {
            return null;
        }

        $form = new FormMetadata();
        $form->setKey($key);
        foreach ($sections as $section) {
            $builder = new SettingsSectionBuilder(self::sectionName($section));
            $section->build($builder);
            if (\array_key_exists($builder->name(), $form->getItems())) {
                throw new \LogicException(\sprintf('Two settings sections on the "%s" tab are named "%s"; the part of the key after the first dot must be unique per tab.', $tab, $builder->name()));
            }
            $form->addItem($builder->isCollapsed()
                ? $this->factory->collapsedSection($builder, $section::key(), $section::payloadKeys(), $locale)
                : $this->factory->section($builder, $section::key(), $locale));
        }
        $form->setSchema($this->schema->getMetadata(array_values($form->getItems())));

        return $form;
    }

    private static function sectionName(FormSettingsSectionInterface $section): string
    {
        $key = $section::key();
        $dot = strpos($key, '.');

        return $dot === false ? $key : substr($key, $dot + 1);
    }
}
