<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\FieldType\Handler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\CheckboxFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\CheckboxWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\ConsentFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\ContentBlockFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\DateFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\EmailFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\FileUploadFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\HiddenFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\IntegerFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\NumberFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\QuantityWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\RadioWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\RepeatableGroupFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\TelFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\TextareaFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\TextFieldTypeHandler;

final class FieldTypePaletteCategoryTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<FieldTypePresentationInterface>, string}>
     */
    public static function bundleFieldTypes(): iterable
    {
        yield 'text' => [TextFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_BASIC];
        yield 'email' => [EmailFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_BASIC];
        yield 'textarea' => [TextareaFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_BASIC];
        yield 'tel' => [TelFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_BASIC];
        yield 'date' => [DateFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_BASIC];
        yield 'number' => [NumberFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_BASIC];
        yield 'integer' => [IntegerFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_BASIC];
        yield 'checkbox' => [CheckboxFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_CHOICE];
        yield 'consent' => [ConsentFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_CHOICE];
        yield 'choice with price' => [ChoiceWithPriceFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_CHOICE];
        yield 'radio with price' => [RadioWithPriceFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_CHOICE];
        yield 'checkbox with price' => [CheckboxWithPriceFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_PRICE];
        yield 'quantity with price' => [QuantityWithPriceFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_PRICE];
        yield 'content block' => [ContentBlockFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_CONTENT];
        yield 'file upload' => [FileUploadFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_ADVANCED];
        yield 'hidden' => [HiddenFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_ADVANCED];
        yield 'repeatable group' => [RepeatableGroupFieldTypeHandler::class, FieldTypePresentationInterface::CATEGORY_ADVANCED];
    }

    /**
     * @param class-string<FieldTypePresentationInterface> $handlerClass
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
