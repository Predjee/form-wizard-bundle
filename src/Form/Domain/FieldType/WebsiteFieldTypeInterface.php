<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\FieldType;

use Yiggle\Hive\Shared\Domain\Types;

/**
 * How a field type renders on the website, as a Symfony form field.
 *
 * @phpstan-import-type Config from Types
 *
 * @api
 */
interface WebsiteFieldTypeInterface
{
    /**
     * @return class-string
     */
    public function getSymfonyType(): string;

    /**
     * @param Config $config
     * @return array<string, mixed>
     */
    public function buildSymfonyOptions(array $config): array;
}
