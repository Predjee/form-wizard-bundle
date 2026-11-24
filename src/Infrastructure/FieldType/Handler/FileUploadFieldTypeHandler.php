<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\FieldType\Handler;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Domain\Model\File\FileKind;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Presentation\Web\Form\Type\WizardFileUploadType;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType]
final class FileUploadFieldTypeHandler extends AbstractWizardFieldTypeHandler
{
    public const string ADMIN_MAIL_LINK = 'link';

    public const string ADMIN_MAIL_ATTACHMENT = 'attachment';

    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.uploads.max_file_size_mb')]
        private readonly int $maxFileSizeMb = 10,
    ) {
    }

    #[\Override]
    public function getKey(): string
    {
        return 'file_upload';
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
                    'title' => 'yiggle_form_wizard.admin.field.file_upload.kinds',
                    'info_text' => 'yiggle_form_wizard.admin.field.file_upload.kinds_info',
                ],
                'colspan' => 12,
                'params' => [[
                    'name' => 'values',
                    'type' => 'collection',
                    'value' => array_map(static fn (FileKind $kind): array => [
                        'name' => $kind->value,
                        'title' => 'yiggle_form_wizard.admin.field.file_upload.kind.' . $kind->value,
                    ], FileKind::cases()),
                ]],
            ],
            [
                'name' => 'maxSizeMb',
                'type' => 'number',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.file_upload.max_size',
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
                    'title' => 'yiggle_form_wizard.admin.field.file_upload.max_files',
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
                'name' => 'adminMail',
                'type' => 'single_select',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.file_upload.admin_mail',
                ],
                'colspan' => 4,
                'params' => [[
                    'name' => 'values',
                    'type' => 'collection',
                    'value' => [[
                        'name' => self::ADMIN_MAIL_LINK,
                        'title' => 'yiggle_form_wizard.admin.field.file_upload.admin_mail_link',
                    ], [
                        'name' => self::ADMIN_MAIL_ATTACHMENT,
                        'title' => 'yiggle_form_wizard.admin.field.file_upload.admin_mail_attachment',
                    ]],
                ]],
            ],
            [
                'name' => 'help',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.text.help',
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

    /**
     * @param array<string, mixed> $config
     */
    public static function sendsAttachments(array $config): bool
    {
        return FieldConfig::of($config)->string('adminMail', self::ADMIN_MAIL_LINK) === self::ADMIN_MAIL_ATTACHMENT;
    }

    #[\Override]
    protected function shouldUseNotBlankForRequired(): bool
    {
        // The upload type checks required itself, because its data is a list of already stored files.
        return false;
    }
}
