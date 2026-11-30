<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FileUploadAdminMail;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Form\Domain\Model\FileKind;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\Form\Type\WizardFileUploadType;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class FileUploadFieldTypeHandler extends AbstractWizardFieldTypeHandler implements FieldTypePresentationInterface
{
    public const string KEY = CoreFieldType::FILE_UPLOAD;

    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.uploads.max_file_size_mb')]
        private readonly int $maxFileSizeMb = 10,
    ) {
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return WizardFileUploadType::class;
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [ConditionOperator::IsFilled, ConditionOperator::IsEmpty];
    }

    #[\Override]
    public function isAllowedInsideRepeatableGroup(): bool
    {
        return false;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'kinds',
                'type' => 'select',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.file_upload.kinds',
                    'info_text' => 'yiggle_form_wizard.form.field.file_upload.kinds_info',
                ],
                'colspan' => 12,
                'params' => [[
                    'name' => 'values',
                    'type' => 'collection',
                    'value' => array_map(static fn (FileKind $kind): array => [
                        'name' => $kind->value,
                        'title' => 'yiggle_form_wizard.form.field.file_upload.kind.' . $kind->value,
                    ], FileKind::cases()),
                ]],
            ],
            [
                'name' => 'maxSizeMb',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.file_upload.max_size',
                ],
                'colspan' => 4,
                'params' => [[
                    'name' => 'min',
                    'value' => '1',
                ], [
                    'name' => 'max',
                    'value' => (string) $this->maxFileSizeMb,
                ]],
            ],
            [
                'name' => 'maxFiles',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.file_upload.max_files',
                ],
                'colspan' => 4,
                'params' => [[
                    'name' => 'min',
                    'value' => '1',
                ], [
                    'name' => 'max',
                    'value' => '20',
                ]],
            ],
            [
                'name' => FileUploadAdminMail::CONFIG_KEY,
                'type' => 'single_select',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.file_upload.admin_mail',
                ],
                'colspan' => 4,
                'params' => [[
                    'name' => 'values',
                    'type' => 'collection',
                    'value' => [[
                        'name' => FileUploadAdminMail::Link->value,
                        'title' => 'yiggle_form_wizard.form.field.file_upload.admin_mail_link',
                    ], [
                        'name' => FileUploadAdminMail::Attachment->value,
                        'title' => 'yiggle_form_wizard.form.field.file_upload.admin_mail_attachment',
                    ]],
                ]],
            ],
            [
                'name' => 'help',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.text.help',
                ],
                'colspan' => 12,
            ],
        ];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $maxSize = FieldConfig::of($config)->int('maxSizeMb', 0);

        return [
            'kinds' => FieldConfig::of($config)->strings('kinds'),
            'max_size_mb' => $maxSize > 0 ? min($maxSize, $this->maxFileSizeMb) : $this->maxFileSizeMb,
            'max_files' => max(1, FieldConfig::of($config)->int('maxFiles', 1)),
            'help' => FieldConfig::of($config)->nullableString('help'),
        ];
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-upload';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_ADVANCED;
    }

    #[\Override]
    protected function shouldUseNotBlankForRequired(): bool
    {
        // The upload type checks required itself, because its data is a list of already stored files.
        return false;
    }
}
