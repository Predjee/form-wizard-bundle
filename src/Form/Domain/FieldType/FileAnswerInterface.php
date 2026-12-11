<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Types;

/**
 * A field type whose answer is a list of uploaded files: mails list them, and the organisation's mail links or
 * attaches them as the field says.
 *
 * @phpstan-import-type Config from Types
 *
 * @api
 */
interface FileAnswerInterface
{
    /**
     * @param Config $config
     */
    public function adminMail(array $config): FileUploadAdminMail;
}
