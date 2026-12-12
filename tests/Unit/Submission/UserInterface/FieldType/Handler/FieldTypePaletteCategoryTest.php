<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\FieldType\Handler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\FieldType\AdminFieldTypeInterface;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CheckboxFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CheckboxWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\ConsentFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\ContentBlockFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\DateFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\EmailFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\FileUploadFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\HiddenFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\IntegerFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\NumberFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\QuantityWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\RadioWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\RepeatableGroupFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TelFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TextareaFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TextFieldTypeHandler;

final class FieldTypePaletteCategoryTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<AdminFieldTypeInterface>, string}>
     */
    public static function bundleFieldTypes(): iterable
    {
        yield 'text' => [TextFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_BASIC];
        yield 'email' => [EmailFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_BASIC];
        yield 'textarea' => [TextareaFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_BASIC];
        yield 'tel' => [TelFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_BASIC];
        yield 'date' => [DateFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_BASIC];
        yield 'number' => [NumberFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_BASIC];
        yield 'integer' => [IntegerFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_BASIC];
        yield 'checkbox' => [CheckboxFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_CHOICE];
        yield 'consent' => [ConsentFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_CHOICE];
        yield 'choice with price' => [ChoiceWithPriceFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_CHOICE];
        yield 'radio with price' => [RadioWithPriceFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_CHOICE];
        yield 'checkbox with price' => [CheckboxWithPriceFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_PRICE];
        yield 'quantity with price' => [QuantityWithPriceFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_PRICE];
        yield 'content block' => [ContentBlockFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_CONTENT];
        yield 'file upload' => [FileUploadFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_ADVANCED];
        yield 'hidden' => [HiddenFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_ADVANCED];
        yield 'repeatable group' => [RepeatableGroupFieldTypeHandler::class, AdminFieldTypeInterface::CATEGORY_ADVANCED];
    }

    /**
     * @param class-string<AdminFieldTypeInterface> $handlerClass
     */
    #[DataProvider('bundleFieldTypes')]
    public function testBundleFieldTypeLandsInItsPaletteGroup(string $handlerClass, string $expectedCategory): void
    {
        // The category is a constant per type, so the handler's collaborators are not needed.
        $handler = new \ReflectionClass($handlerClass)->newInstanceWithoutConstructor();

        self::assertSame($expectedCategory, $handler->getAdminCategory());
        self::assertNotSame('', $handler->getAdminIcon());
    }
}
