<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Application\Admin\Inbox;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Application\Admin\Inbox\RefundedInboxFilter;
use Yiggle\Hive\Ordering\Application\Admin\Inbox\RefundedSubmissionsInterface;
use Yiggle\Hive\Payment\Application\Admin\Inbox\AwaitingPaymentInboxFilter;
use Yiggle\Hive\Payment\Application\Admin\Inbox\ChargedBackInboxFilter;
use Yiggle\Hive\Payment\Application\Admin\Inbox\ChargedBackSubmissionsInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Submission\Application\Admin\Inbox\InboxFilterInterface;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;

final class MoneyInboxFiltersTest extends TestCase
{
    /**
     * @param list<string> $chips
     */
    #[DataProvider('paymentSetups')]
    public function testAFormIsOfferedOnlyTheMoneyChipsItCanHave(PaymentSettings $paymentSettings, array $chips): void
    {
        $form = new Form('wizard');
        $charges = PaymentProfiles::charges(InMemoryFormPaymentSettings::with($form, $paymentSettings));
        $filters = [
            new AwaitingPaymentInboxFilter($charges),
            new RefundedInboxFilter(self::noRefunds(), $charges),
            new ChargedBackInboxFilter(self::noChargebacks(), $charges),
        ];

        $offered = array_values(array_map(
            static fn (InboxFilterInterface $filter): string => $filter->key(),
            array_filter($filters, static fn (InboxFilterInterface $filter): bool => $filter->isOfferedFor($form)),
        ));

        self::assertSame($chips, $offered);
    }

    /**
     * @return iterable<string, array{PaymentSettings, list<string>}>
     */
    public static function paymentSetups(): iterable
    {
        yield 'free form' => [new PaymentSettings(PaymentMode::Online), []];
        yield 'paid offline' => [new PaymentSettings(PaymentMode::Offline, fixedAmount: '10.00'), ['refunded']];
        yield 'paid online' => [new PaymentSettings(PaymentMode::Online, fixedAmount: '10.00'), ['awaiting_payment', 'refunded', 'charged_back']];
    }

    private static function noRefunds(): RefundedSubmissionsInterface
    {
        return new class() implements RefundedSubmissionsInterface {
            #[\Override]
            public function refundedSubmissionsOf(string $formUuid): array
            {
                return [];
            }
        };
    }

    private static function noChargebacks(): ChargedBackSubmissionsInterface
    {
        return new class() implements ChargedBackSubmissionsInterface {
            #[\Override]
            public function chargedBackSubmissionsOf(string $formUuid): array
            {
                return [];
            }
        };
    }
}
