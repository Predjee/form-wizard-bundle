<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Commerce\Application\Tax;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Commerce\Application\OrderLine\OrderLineSourceInterface;
use Yiggle\Hive\Commerce\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Commerce\Application\Tax\FormTaxCategories;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceInterface;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Application\OptionSource\SourceOption;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

final class FormTaxCategoriesTest extends TestCase
{
    public function testAFormWithoutVatRatesUsesNoKindOfVat(): void
    {
        $form = self::form([
            'price' => '10.00',
        ]);

        self::assertSame([], self::categories()->of($form));
    }

    public function testRatesOnFieldsAndInRepeatingGroupsAreCollected(): void
    {
        $form = self::form([
            'vatRate' => '9',
        ], [
            'rowFields' => [[
                'type' => 'number',
                'vatRate' => 'reduced',
            ], [
                'type' => 'number',
                'vatRate' => 'zero',
            ]],
        ]);

        self::assertSame([TaxCategory::Reduced, TaxCategory::Zero], self::categories()->of($form));
    }

    public function testSourcedOptionsBringTheirOwnCategory(): void
    {
        $form = new WizardForm('form');
        $step = new WizardStep('step');
        $form->addStep($step);
        $field = new WizardField('menu');
        $field->setType(CoreFieldType::CHOICE_WITH_PRICE);
        $field->setConfig([
            'optionSource' => 'menu',
        ]);
        $step->addStepField(new WizardStepField($step, $field));

        $source = new class() implements OptionSourceInterface {
            public function label(): string
            {
                return 'Menu';
            }

            public function options(): array
            {
                return [new SourceOption('soup', 'Soup', 500, TaxCategory::Reduced), new SourceOption('free', 'Free', 0)];
            }
        };

        self::assertSame([TaxCategory::Reduced], self::categories(new OptionSourceRegistry(new ServiceLocator([
            'menu' => static fn (): OptionSourceInterface => $source,
        ])))->of($form));
    }

    public function testAKindWithOrderLinesMayUseEveryKindOfVat(): void
    {
        $source = self::createStub(OrderLineSourceInterface::class);
        $lines = new OrderLineSourceRegistry(new ServiceLocator([
            'cart' => static fn (): OrderLineSourceInterface => $source,
        ]), [
            'cart' => 'form',
        ]);

        self::assertSame(TaxCategory::cases(), new FormTaxCategories(new OptionSourceRegistry(), $lines)->of(self::form([])));
    }

    /**
     * @param array<string, mixed> ...$configs
     */
    private static function form(array ...$configs): WizardForm
    {
        $form = new WizardForm('form');
        $step = new WizardStep('step');
        $form->addStep($step);
        foreach ($configs as $index => $config) {
            $field = new WizardField('field-' . $index);
            $field->setType('number');
            $field->setConfig($config);
            $step->addStepField(new WizardStepField($step, $field));
        }

        return $form;
    }

    private static function categories(OptionSourceRegistry $sources = new OptionSourceRegistry()): FormTaxCategories
    {
        return new FormTaxCategories($sources, new OrderLineSourceRegistry());
    }
}
