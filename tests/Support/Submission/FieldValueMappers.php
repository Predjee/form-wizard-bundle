<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Submission;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CountryFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\DateFieldTypeHandler;

/**
 * The answer mapper with the core field types whose answers read differently than stored.
 */
final class FieldValueMappers
{
    public static function core(): FieldValueMapper
    {
        $translator = new IdentityTranslator();

        return new FieldValueMapper(new FieldTypeRegistry(new ServiceLocator([
            CoreFieldType::COUNTRY => static fn (): CountryFieldTypeHandler => new CountryFieldTypeHandler($translator),
            CoreFieldType::DATE => static fn (): DateFieldTypeHandler => new DateFieldTypeHandler($translator),
        ])));
    }
}
