<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Translation\LocaleSwitcher;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Application\Media\MediaUrlResolverInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\Form\Type\WizardContentBlockType;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class ContentBlockFieldTypeHandler extends AbstractWizardFieldTypeHandler implements DisplayOnlyFieldTypeInterface, FieldTypePresentationInterface
{
    public const string KEY = CoreFieldType::CONTENT_BLOCK;

    public function __construct(
        private readonly LocaleSwitcher $locales,
        private readonly ?MediaUrlResolverInterface $media = null,
    ) {
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return WizardContentBlockType::class;
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [];
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'content',
                'type' => 'text_editor',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.content_block.content',
                ],
                'colspan' => 12,
            ],
            [
                'name' => 'image',
                'type' => 'single_media_selection',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.content_block.image',
                ],
                'colspan' => 6,
                'params' => [[
                    'name' => 'types',
                    'value' => 'image',
                ]],
            ],
            [
                'name' => 'imageAlt',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.content_block.image_alt',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'showLabel',
                'type' => 'checkbox',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.content_block.show_label',
                ],
                'colspan' => 12,
            ],
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        return [];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $image = FieldConfig::of($config)->get('image');
        $mediaId = \is_array($image) && \is_int($image['id'] ?? null) ? $image['id'] : null;
        $locale = $this->locales->getLocale();

        return [
            'content' => FieldConfig::of($config)->nullableString('content'),
            'image_url' => $mediaId !== null ? $this->media?->resolve($mediaId, $locale) : null,
            'image_alt' => FieldConfig::of($config)->string('imageAlt'),
            'show_label' => FieldConfig::of($config)->bool('showLabel'),
        ];
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-newspaper';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_CONTENT;
    }
}
