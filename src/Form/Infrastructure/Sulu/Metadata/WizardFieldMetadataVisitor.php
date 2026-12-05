<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadataVisitorInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TagMetadata;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindRegistry;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;

/**
 * @internal
 */
final readonly class WizardFieldMetadataVisitor implements FormMetadataVisitorInterface
{
    /**
     * @deprecated since 1.0, the block editor is removed in 2.0 at the earliest
     */
    public const string EDITOR_BLOCKS = 'blocks';

    public const string EDITOR_BUILDER = 'builder';

    /**
     * The builder component receives the same step and field types as the block editor through `schema.types`.
     */
    public const string BUILDER_FIELD_TYPE = 'fw_steps_builder';

    /**
     * Tag on every field type with the `icon` and `category` the builder palette shows, and whether it adds a price.
     */
    public const string PRESENTATION_TAG = 'fw_builder';

    public const string DEFAULT_ICON = 'su-pen';

    public function __construct(
        private WizardFieldTypeRegistryInterface $registry,
        private FieldMetadataFactory $fieldFactory,
        private TranslatorInterface $translator,
        private ConditionFieldMetadataFactory $conditionFields,
        #[Autowire(param: 'yiggle_form_wizard.admin.form_editor')]
        private string $formEditor = self::EDITOR_BUILDER,
        private ?WizardFormRepositoryInterface $forms = null,
        private FormKindRegistry $kinds = new FormKindRegistry(),
    ) {
    }

    #[\Override]
    public function visitFormMetadata(FormMetadata $formMetadata, string $locale, array $metadataOptions = []): void
    {
        if ($formMetadata->getKey() !== 'fw_form_steps') {
            return;
        }

        $stepsBlock = new FieldMetadata('steps');
        $stepsBlock->setType($this->formEditor === self::EDITOR_BUILDER ? self::BUILDER_FIELD_TYPE : 'block');
        $stepsBlock->setLabel($this->translator->trans('yiggle_form_wizard.form.steps', [], 'admin', $locale), $locale);
        $stepsBlock->setDefaultType('step');
        $stepsBlock->setMinOccurs(1);
        $stepsBlock->setDisabledCondition(SettingsMetadataFactory::disabledFor(FormSettingsSections::STEPS));

        $stepType = new FormMetadata();
        $stepType->setKey('step');
        $stepType->setTitle($this->translator->trans('yiggle_form_wizard.form.step', [], 'admin', $locale), $locale);

        $this->addStepFields($stepType, $locale);

        $fieldsBlock = new FieldMetadata('fields');
        $fieldsBlock->setType('block');
        $fieldsBlock->setLabel($this->translator->trans('yiggle_form_wizard.form.fields', [], 'admin', $locale), $locale);

        $handlers = $this->handlersFor($metadataOptions['id'] ?? null);
        if (! empty($handlers)) {
            $firstHandlerKey = array_key_first($handlers);
            $fieldsBlock->setDefaultType((string) $firstHandlerKey);
        }
        foreach ($handlers as $key => $handler) {
            $fieldType = $this->fieldFactory->createFromHandler($key, $handler, $locale);
            $fieldType->addItem($this->conditionFields->createConditionField('field', $locale));
            $fieldType->addTag($this->presentationTag($handler));
            $fieldsBlock->addType($fieldType);
        }

        $stepType->addItem($fieldsBlock);
        $stepsBlock->addType($stepType);
        $formMetadata->addItem($stepsBlock);
    }

    /**
     * The field types the form's kind offers (FW-992); every type while the form is unknown.
     *
     * @return array<string, WizardFieldTypeHandlerInterface>
     */
    private function handlersFor(mixed $formId): array
    {
        $handlers = $this->registry->all();
        $form = \is_string($formId) && $formId !== '' ? $this->forms?->findByUuid($formId) : null;
        if ($form === null) {
            return $handlers;
        }

        return array_filter($handlers, fn (string $key): bool => $this->kinds->allowsFieldType($form, $key), \ARRAY_FILTER_USE_KEY);
    }

    private function addStepFields(FormMetadata $stepType, string $locale): void
    {
        $titleField = new FieldMetadata('title');
        $titleField->setType('text_line');
        $titleField->setLabel($this->translator->trans('yiggle_form_wizard.form.step_title', [], 'admin', $locale), $locale);
        $titleField->setRequired(true);
        $stepType->addItem($titleField);

        $instructionField = new FieldMetadata('stepInstruction');
        $instructionField->setType('text_area');
        $instructionField->setLabel($this->translator->trans('yiggle_form_wizard.form.step_instruction', [], 'admin', $locale), $locale);
        $stepType->addItem($instructionField);

        $stepType->addItem($this->conditionFields->createConditionField('step', $locale));
        $stepType->addItem($this->conditionFields->createIdField());
    }

    private function presentationTag(WizardFieldTypeHandlerInterface $handler): TagMetadata
    {
        $icon = self::DEFAULT_ICON;
        $category = FieldTypePresentationInterface::CATEGORY_ADVANCED;
        if ($handler instanceof FieldTypePresentationInterface) {
            $icon = $handler->getAdminIcon() !== '' ? $handler->getAdminIcon() : $icon;
            $category = \in_array($handler->getAdminCategory(), FieldTypePresentationInterface::CATEGORIES, true)
                ? $handler->getAdminCategory()
                : $category;
        }

        $tag = new TagMetadata();
        $tag->setName(self::PRESENTATION_TAG);
        $tag->setAttributes([
            'icon' => $icon,
            'category' => $category,
            'priced' => $handler instanceof PriceAwareFieldTypeHandlerInterface ? 'true' : 'false',
        ]);

        return $tag;
    }
}
