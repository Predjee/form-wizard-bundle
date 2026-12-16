<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Tax\Application;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceInterface;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Application\OptionSource\SourceOption;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceInterface;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tax\Application\FormSales;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryShopSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;

final class FormSalesTest extends TestCase
{
    public function testAFormFollowsTheShopUntilItHasItsOwnCustomers(): void
    {
        $form = self::form([]);
        $shop = new ShopSettings();
        $shop->changeCustomers(Buyers::ConsumersAndBusinesses, SalesRegion::Abroad);

        $followsShop = self::sales($form, new PaymentSettings(), $shop)->of($form);
        self::assertSame([Buyers::ConsumersAndBusinesses, SalesRegion::Abroad], [$followsShop->buyers, $followsShop->region]);

        $own = self::sales($form, new PaymentSettings()->withOwnCustomers(Buyers::Consumers, SalesRegion::HomeCountry), $shop)->of($form);
        self::assertSame([Buyers::Consumers, SalesRegion::HomeCountry], [$own->buyers, $own->region]);
    }

    public function testWithoutShopSettingsAFormSellsToConsumersAtHome(): void
    {
        $form = self::form([]);
        $sales = self::sales($form, new PaymentSettings(), null)->of($form);

        self::assertSame([Buyers::Consumers, SalesRegion::HomeCountry, [SupplyKind::Admission]], [$sales->buyers, $sales->region, $sales->kinds]);
    }

    public function testPricesSellAdmissionUnlessTheirFieldOrARepeatingGroupSaysOtherwise(): void
    {
        $form = self::form([
            'price' => '10.00',
        ], [
            SupplyKind::CONFIG_KEY => 'virtual_event',
        ], [
            'rowFields' => [[
                'type' => 'number',
                SupplyKind::CONFIG_KEY => 'goods_sent',
            ], [
                'type' => 'number',
                SupplyKind::CONFIG_KEY => 'unknown',
            ]],
        ]);

        self::assertSame([SupplyKind::Admission, SupplyKind::GoodsSent, SupplyKind::VirtualEvent], self::sales($form)->of($form)->kinds);
    }

    public function testSourcedOptionsBringTheirOwnKind(): void
    {
        $form = new Form('form');
        $step = new Step('step');
        $form->addStep($step);
        $field = new Field('downloads');
        $field->changeType(CoreFieldType::CHOICE_WITH_PRICE);
        $field->configure([
            'optionSource' => 'downloads',
        ]);
        $step->addStepField(new StepField($step, $field));
        $source = new class() implements OptionSourceInterface {
            public function label(): string
            {
                return 'Downloads';
            }

            public function options(): array
            {
                return [new SourceOption('ebook', 'E-book', 900, TaxCategory::Standard, supplyKind: SupplyKind::Digital), new SourceOption('free', 'Free', 0)];
            }
        };
        $sources = new OptionSourceRegistry(new ServiceLocator([
            'downloads' => static fn (): OptionSourceInterface => $source,
        ]));

        self::assertSame([SupplyKind::Admission, SupplyKind::Digital], self::sales($form, sources: $sources)->of($form)->kinds);
    }

    public function testAKindWithOrderLinesMaySellEverything(): void
    {
        $form = self::form([]);
        $source = self::createStub(OrderLineSourceInterface::class);
        $lines = new OrderLineSourceRegistry(new ServiceLocator([
            'cart' => static fn (): OrderLineSourceInterface => $source,
        ]), [
            'cart' => 'form',
        ]);

        self::assertSame(SupplyKind::cases(), self::sales($form, lines: $lines)->of($form)->kinds);
    }

    /**
     * @param array<string, mixed> ...$configs
     */
    private static function form(array ...$configs): Form
    {
        $form = new Form('form');
        $step = new Step('step');
        $form->addStep($step);
        foreach ($configs as $index => $config) {
            $field = new Field('field-' . $index);
            $field->changeType('number');
            $field->configure($config);
            $step->addStepField(new StepField($step, $field));
        }

        return $form;
    }

    private static function sales(
        Form $form,
        PaymentSettings $settings = new PaymentSettings(),
        ?ShopSettings $shop = new ShopSettings(),
        OptionSourceRegistry $sources = new OptionSourceRegistry(),
        OrderLineSourceRegistry $lines = new OrderLineSourceRegistry(),
    ): FormSales {
        return new FormSales(InMemoryFormPaymentSettings::with($form, $settings), new InMemoryShopSettings($shop), $sources, $lines);
    }
}
