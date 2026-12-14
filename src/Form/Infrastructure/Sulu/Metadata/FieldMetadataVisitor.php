<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadataVisitorInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TagMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Kind\FormKindRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\AdminFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;

/**
 * @internal
 */
final readonly class FieldMetadataVisitor implements FormMetadataVisitorInterface
{
    /**
     * The builder component receives the step and field types through `schema.types`, and the currency prices of the
     * form are entered in through its `currency` option; `sellsToBusinesses` tells whether net prices are a common choice.
     */
    public const string BUILDER_FIELD_TYPE = 'hive_steps_builder';

    /**
     * Tag on every field type with the `icon` and `category` the builder palette shows, whether it adds a price, and
     * whether the palette offers it: a type with price settings only while the installation offers prices, never
     * depending on the form, because a price field is what makes a free form cost money.
     */
    public const string PRESENTATION_TAG = 'hive_builder';

    public const string DEFAULT_ICON = 'su-pen';

    public function __construct(
        private FieldTypeRegistryInterface $registry,
        private FieldMetadataFactory $fieldFactory,
        private TranslatorInterface $translator,
        private ConditionFieldMetadataFactory $conditionFields,
        private ?FormRepositoryInterface $forms = null,
        private FormKindRegistry $kinds = new FormKindRegistry(),
        private PriceCalculatorInterface $prices = new NullPriceCalculator(),
        private FormPaymentProfileInterface $payments = new NoPaymentProfile(),
    ) {
    }

    #[\Override]
    public function visitFormMetadata(FormMetadata $formMetadata, string $locale, array $metadataOptions = []): void
    {
        if ($formMetadata->getKey() !== 'hive_form_steps') {
            return;
        }

        $stepsBlock = new FieldMetadata('steps');
        $stepsBlock->setType(self::BUILDER_FIELD_TYPE);
        $stepsBlock->setLabel($this->translator->trans('yiggle_hive.form.steps', [], 'admin', $locale), $locale);
        $stepsBlock->setDefaultType('step');
        $stepsBlock->setMinOccurs(1);
        $stepsBlock->setDisabledCondition(SettingsMetadataFactory::disabledFor(FormSettingsSections::STEPS));

        $formId = $metadataOptions['id'] ?? null;
        $form = \is_string($formId) && $formId !== '' ? $this->forms?->findByUuid($formId) : null;
        if ($form !== null) {
            $currency = new OptionMetadata();
            $currency->setName('currency');
            $currency->setValue($this->payments->currency($form));
            $stepsBlock->addOption($currency);
            $businesses = new OptionMetadata();
            $businesses->setName('sellsToBusinesses');
            $businesses->setValue($this->payments->sellsToBusinesses($form));
            $stepsBlock->addOption($businesses);
        }

        $stepType = new FormMetadata();
        $stepType->setKey('step');
        $stepType->setTitle($this->translator->trans('yiggle_hive.form.step', [], 'admin', $locale), $locale);

        $this->addStepFields($stepType, $locale);

        $fieldsBlock = new FieldMetadata('fields');
        $fieldsBlock->setType('block');
        $fieldsBlock->setLabel($this->translator->trans('yiggle_hive.form.fields', [], 'admin', $locale), $locale);

        $handlers = $this->handlersFor($form);
        if (! empty($handlers)) {
            $firstHandlerKey = array_key_first($handlers);
            $fieldsBlock->setDefaultType((string) $firstHandlerKey);
        }
        foreach ($handlers as $key => $handler) {
            $fieldType = $this->fieldFactory->createFromHandler($key, $handler, $locale);
            $fieldType->addItem($this->conditionFields->createConditionField('field', $locale));
            $fieldType->addTag($this->presentationTag($key, $handler));
            $fieldsBlock->addType($fieldType);
        }

        $stepType->addItem($fieldsBlock);
        $stepsBlock->addType($stepType);
        $formMetadata->addItem($stepsBlock);
    }

    /**
     * The field types the form's kind offers; every type while the form is unknown.
     *
     * @return array<string, FieldTypeHandlerInterface>
     */
    private function handlersFor(?FormInterface $form): array
    {
        $handlers = $this->registry->all();
        if ($form === null) {
            return $handlers;
        }

        return array_filter($handlers, fn (string $key): bool => $this->kinds->allowsFieldType($form, $key), \ARRAY_FILTER_USE_KEY);
    }

    private function addStepFields(FormMetadata $stepType, string $locale): void
    {
        $titleField = new FieldMetadata('title');
        $titleField->setType('text_line');
        $titleField->setLabel($this->translator->trans('yiggle_hive.form.step_title', [], 'admin', $locale), $locale);
        $titleField->setRequired(true);
        $stepType->addItem($titleField);

        $instructionField = new FieldMetadata('stepInstruction');
        $instructionField->setType('text_area');
        $instructionField->setLabel($this->translator->trans('yiggle_hive.form.step_instruction', [], 'admin', $locale), $locale);
        $stepType->addItem($instructionField);

        $stepType->addItem($this->conditionFields->createConditionField('step', $locale));
        $stepType->addItem($this->conditionFields->createIdField());
    }

    private function presentationTag(string $key, AdminFieldTypeInterface $handler): TagMetadata
    {
        $icon = $handler->getAdminIcon() !== '' ? $handler->getAdminIcon() : self::DEFAULT_ICON;
        $category = \in_array($handler->getAdminCategory(), AdminFieldTypeInterface::CATEGORIES, true)
            ? $handler->getAdminCategory()
            : AdminFieldTypeInterface::CATEGORY_ADVANCED;

        $tag = new TagMetadata();
        $tag->setName(self::PRESENTATION_TAG);
        $tag->setAttributes([
            'icon' => $icon,
            'category' => $category,
            'priced' => $this->prices->pricesFieldType($key) ? 'true' : 'false',
            'offered' => $this->payments->offersPrices() || ! self::hasPriceSettings($handler) ? 'true' : 'false',
        ]);

        return $tag;
    }

    private static function hasPriceSettings(AdminFieldTypeInterface $handler): bool
    {
        return self::declaresPricePart($handler->getSuluProperties());
    }

    /**
     * @param array<mixed> $properties Sulu property configurations, also those of the types inside a block
     */
    private static function declaresPricePart(array $properties): bool
    {
        foreach ($properties as $property) {
            if (! \is_array($property)) {
                continue;
            }
            if (($property[AdminFieldTypeInterface::PART] ?? null) === CoreFieldType::PRICE_PART) {
                return true;
            }
            foreach (\is_array($property['types'] ?? null) ? $property['types'] : [] as $type) {
                if (\is_array($type) && \is_array($type['properties'] ?? null) && self::declaresPricePart($type['properties'])) {
                    return true;
                }
            }
        }

        return false;
    }
}
