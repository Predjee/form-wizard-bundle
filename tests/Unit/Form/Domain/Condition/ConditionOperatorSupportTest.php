<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Domain\Condition;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CheckboxFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CheckboxWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\DateFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\EmailFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\IntegerFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\NumberFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\RadioWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\RepeatableGroupFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TelFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TextareaFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TextFieldTypeHandler;

final class ConditionOperatorSupportTest extends TestCase
{
    /** @param class-string<WizardFieldTypeHandlerInterface> $class
     * @param list<string> $expected
     */
    #[DataProvider('handlers')]
    public function testHandlersOfferMeaningfulOperators(string $class, array $expected): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $handler = match ($class) {
            CheckboxFieldTypeHandler::class, TextFieldTypeHandler::class, TextareaFieldTypeHandler::class => new $class(),
            RepeatableGroupFieldTypeHandler::class => new RepeatableGroupFieldTypeHandler(new WizardFieldTypeRegistry(new ServiceLocator([])), $translator, 50),
            default => new $class($translator),
        };
        self::assertSame($expected, array_map(static fn (ConditionOperator $operator): string => $operator->value, $handler->getSupportedConditionOperators()));
    }

    /**
     * @return iterable<string, array{class-string<WizardFieldTypeHandlerInterface>, list<string>}>
     */
    public static function handlers(): iterable
    {
        $text = ['is', 'is_not', 'is_filled', 'is_empty'];
        foreach ([TextFieldTypeHandler::class, TextareaFieldTypeHandler::class, EmailFieldTypeHandler::class, TelFieldTypeHandler::class] as $class) {
            yield $class => [$class, [...$text, 'contains']];
        }
        yield DateFieldTypeHandler::class => [DateFieldTypeHandler::class, $text];
        foreach ([NumberFieldTypeHandler::class, IntegerFieldTypeHandler::class] as $class) {
            yield $class => [$class, [...$text, 'greater_than', 'less_than']];
        }
        foreach ([ChoiceWithPriceFieldTypeHandler::class, RadioWithPriceFieldTypeHandler::class] as $class) {
            yield $class => [$class, [...$text, 'is_one_of', 'is_none_of']];
        }
        foreach ([CheckboxFieldTypeHandler::class, CheckboxWithPriceFieldTypeHandler::class] as $class) {
            yield $class => [$class, ['is_checked', 'is_not_checked', 'is_filled', 'is_empty']];
        }
        yield RepeatableGroupFieldTypeHandler::class => [RepeatableGroupFieldTypeHandler::class, ['is_filled', 'is_empty']];
    }
}
