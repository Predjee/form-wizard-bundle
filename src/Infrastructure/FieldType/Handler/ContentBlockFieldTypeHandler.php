<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\FieldType\Handler;

use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\FormWizardBundle\Application\Contract\MediaUrlResolverInterface;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Type\WizardContentBlockType;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType]
final class ContentBlockFieldTypeHandler extends AbstractWizardFieldTypeHandler implements DisplayOnlyFieldTypeInterface
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ?MediaUrlResolverInterface $media = null,
    ) {
    }

    #[\Override]
    public function getKey(): string
    {
        return 'content_block';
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
                    'title' => 'yiggle_form_wizard.admin.field.content_block.content',
                ],
                'colspan' => 12,
            ],
            [
                'name' => 'image',
                'type' => 'single_media_selection',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.content_block.image',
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
                    'title' => 'yiggle_form_wizard.admin.field.content_block.image_alt',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'showLabel',
                'type' => 'checkbox',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.content_block.show_label',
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
        $image = $config['image'] ?? null;
        $mediaId = \is_array($image) && \is_int($image['id'] ?? null) ? $image['id'] : null;
        $locale = $this->requestStack->getCurrentRequest()?->getLocale() ?? 'en';

        return [
            'content' => \is_string($config['content'] ?? null) ? $config['content'] : null,
            'image_url' => $mediaId !== null ? $this->media?->resolve($mediaId, $locale) : null,
            'image_alt' => \is_string($config['imageAlt'] ?? null) ? $config['imageAlt'] : '',
            'show_label' => ($config['showLabel'] ?? false) === true,
        ];
    }
}
