<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Types;

/**
 * Mails list them; the organisation's mail links or attaches them as the field says.
 *
 * @phpstan-import-type Config from Types
 * @api
 */
interface FileAnswerInterface
{
    /**
     * @param Config $config
     */
    public function adminMail(array $config): FileUploadAdminMail;
}
