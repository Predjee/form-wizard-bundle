<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Pricing\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptView;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Pricing\Application\PriceCalculator;
use Yiggle\Hive\Tax\Application\FormSales;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryShopSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Tax\EuVatTaxes;
use Yiggle\Hive\Tests\Support\Tax\VatFormFixture;

final class ReceiptViewTest extends TestCase
{
    use VatFormFixture;

    /**
     * @return iterable<string, array{Buyers, ?string, ReceiptView}>
     */
    public static function buyers(): iterable
    {
        yield 'consumers only' => [Buyers::Consumers, 'Acme BV', ReceiptView::Consumer];
        yield 'businesses only' => [Buyers::Businesses, null, ReceiptView::Business];
        yield 'both, a private customer' => [Buyers::ConsumersAndBusinesses, null, ReceiptView::Consumer];
        yield 'both, a company' => [Buyers::ConsumersAndBusinesses, 'Acme BV', ReceiptView::Business];
    }

    #[DataProvider('buyers')]
    public function testTheBuyerDecidesTheView(Buyers $buyers, ?string $companyName, ReceiptView $view): void
    {
        $receipt = $this->receiptFor($buyers, $companyName);

        self::assertSame($view, $receipt->getView());
    }

    public function testTheViewLeavesTheAmountsAlone(): void
    {
        $consumer = $this->receiptFor(Buyers::ConsumersAndBusinesses, null);
        $business = $this->receiptFor(Buyers::ConsumersAndBusinesses, 'Acme BV');

        self::assertSame($consumer->getTotalMinor(), $business->getTotalMinor());
        self::assertEquals($consumer->getVatBreakdown(), $business->getVatBreakdown());
    }

    private function receiptFor(Buyers $buyers, ?string $companyName): ReceiptInterface
    {
        $form = $this->form();
        $step = $form->getSteps()->first();
        self::assertNotFalse($step);
        $company = new Field('company');
        $company->rename('company');
        $company->changeType('text');
        $company->configure([
            'role' => FieldRole::CompanyName->value,
        ]);
        $step->addStepField(new StepField($step, $company));

        $paymentSettings = InMemoryFormPaymentSettings::with($form, new PaymentSettings()->withOwnCustomers($buyers, SalesRegion::HomeCountry));
        $calculator = new PriceCalculator(
            new FieldPriceRegistry(new ServiceLocator([])),
            new ConditionEvaluator(),
            paymentSettings: $paymentSettings,
            taxes: EuVatTaxes::quoter(),
            sales: new FormSales($paymentSettings, new InMemoryShopSettings(), new OptionSourceRegistry(), new OrderLineSourceRegistry()),
        );

        $data = $this->data();
        $data['step']['company'] = $companyName ?? '';

        return $calculator->getReceipt($form, $data);
    }
}
