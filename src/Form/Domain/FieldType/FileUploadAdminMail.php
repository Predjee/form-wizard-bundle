<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\FieldType;

use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;

/**
 * How a file upload field hands its files to the admin mail: as a download link (default) or as attachments.
 *
 * @internal
 */
enum FileUploadAdminMail: string
{
    case Link = 'link';
    case Attachment = 'attachment';

    public const string CONFIG_KEY = 'adminMail';

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        return self::tryFrom(FieldConfig::of($config)->string(self::CONFIG_KEY, self::Link->value)) ?? self::Link;
    }
}
