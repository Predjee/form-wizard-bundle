<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Admin\FormStructureRules;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CountryFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\TextFieldTypeHandler;

/**
 * A role or an option source is only stored on a field whose type offers it.
 */
final class FormStructureRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, array<string, mixed>, bool}>
     */
    public static function fields(): iterable
    {
        yield 'billing country on a country field' => [CoreFieldType::COUNTRY, [
            'role' => 'billing_country',
        ], true];
        yield 'first name on a country field' => [CoreFieldType::COUNTRY, [
            'role' => 'first_name',
        ], false];
        yield 'tax number on a text field' => [CoreFieldType::TEXT, [
            'role' => 'tax_id',
        ], true];
        yield 'an option source on a choice with price' => [CoreFieldType::CHOICE_WITH_PRICE, [
            'optionSource' => 'workshops',
        ], true];
        yield 'an option source on a text field' => [CoreFieldType::TEXT, [
            'optionSource' => 'workshops',
        ], false];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('fields')]
    public function testOnlyATypeThatOffersItStoresTheRoleOrSource(string $type, array $config, bool $allowed): void
    {
        $field = new Field();
        $field->changeType($type);
        $field->configure($config);
        $step = new Step('details');
        $step->addStepField(new StepField($step, $field));
        $form = new Form('form');
        $form->addStep($step);

        if (! $allowed) {
            $this->expectException(InvalidFormDefinition::class);
        }

        $this->rules()->assertFieldCapabilities($form);

        $this->addToAssertionCount(1);
    }

    private function rules(): FormStructureRules
    {
        $translator = new IdentityTranslator();

        return new FormStructureRules(new FieldTypeRegistry(new ServiceLocator([
            CoreFieldType::COUNTRY => static fn (): CountryFieldTypeHandler => new CountryFieldTypeHandler($translator),
            CoreFieldType::TEXT => static fn (): TextFieldTypeHandler => new TextFieldTypeHandler(),
            CoreFieldType::CHOICE_WITH_PRICE => static fn (): ChoiceWithPriceFieldTypeHandler => new ChoiceWithPriceFieldTypeHandler($translator),
        ])));
    }
}
