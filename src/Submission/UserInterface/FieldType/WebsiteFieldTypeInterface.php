<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\FieldType;

use Symfony\Component\Form\FormTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypePart;
use Yiggle\Hive\Shared\Domain\Types;

/**
 * Every field type implements it next to FieldTypeHandlerInterface.
 *
 * @phpstan-import-type Config from Types
 * @api
 */
#[FieldTypePart(self::TAG)]
interface WebsiteFieldTypeInterface
{
    public const string TAG = 'yiggle_hive.field_type_website';

    /**
     * @return class-string<FormTypeInterface<mixed>>
     */
    public function getSymfonyType(): string;

    /**
     * @param Config $config
     * @return array<string, mixed>
     */
    public function buildSymfonyOptions(array $config): array;
}
