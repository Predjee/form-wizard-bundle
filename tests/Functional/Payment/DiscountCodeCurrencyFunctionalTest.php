<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Payment;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class DiscountCodeCurrencyFunctionalTest extends FunctionalTestCase
{
    public function testNoCurrencyWhileNoFormTakesCodes(): void
    {
        $this->form('closed', 'EUR', codes: false);

        self::assertNull($this->currency());
    }

    public function testTheOneCurrencyOfTheFormsTakingCodes(): void
    {
        $this->form('first', 'GBP', codes: true);
        $this->form('second', 'GBP', codes: true);
        $this->form('without', 'EUR', codes: false);

        self::assertSame('GBP', $this->currency());
    }

    public function testNoCurrencyWhenFormsTakingCodesChargeInDifferentOnes(): void
    {
        $this->form('pounds', 'GBP', codes: true);
        $this->form('euros', 'EUR', codes: true);

        self::assertNull($this->currency());
    }

    private function form(string $name, string $currency, bool $codes): void
    {
        $form = new Form($name);
        $this->em->persist($form);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(currency: $currency, discountCodesEnabled: $codes)));
        $this->em->flush();
    }

    private function currency(): ?string
    {
        $repository = self::getContainer()->get(FormPaymentSettingsRepositoryInterface::class);
        self::assertInstanceOf(FormPaymentSettingsRepositoryInterface::class, $repository);

        return $repository->discountCodeCurrency();
    }
}
