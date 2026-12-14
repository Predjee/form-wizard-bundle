<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Pricing\UserInterface\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Pricing\Application\FieldType\FieldPriceRegistry;
use Yiggle\Hive\Pricing\UserInterface\Form\ReceiptTriggerDecider;

final class ReceiptTriggerDeciderTest extends TestCase
{
    /**
     * @return iterable<string, array{?FieldRole, bool}>
     */
    public static function roles(): iterable
    {
        yield 'company name' => [FieldRole::CompanyName, true];
        yield 'tax id' => [FieldRole::TaxId, true];
        yield 'billing country' => [FieldRole::BillingCountry, true];
        yield 'first name' => [FieldRole::FirstName, false];
        yield 'no role' => [null, false];
    }

    #[DataProvider('roles')]
    public function testTheCustomersBillingAnswersRefreshTheReceipt(?FieldRole $role, bool $refreshes): void
    {
        $decider = new ReceiptTriggerDecider(new FieldPriceRegistry(new ServiceLocator([])));

        self::assertSame($refreshes, $decider->shouldAttach('text', $role === null ? [] : [
            'role' => $role->value,
        ]));
    }
}
