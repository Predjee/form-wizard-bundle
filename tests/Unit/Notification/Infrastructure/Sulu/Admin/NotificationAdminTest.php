<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Infrastructure\Sulu\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Notification\Infrastructure\Sulu\Admin\NotificationAdmin;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;

final class NotificationAdminTest extends TestCase
{
    public function testWithoutMoneyContextsNoWebhookListensToRefunds(): void
    {
        $admin = new NotificationAdmin(new NoPaymentProfile(), self::noFieldTypes());

        self::assertSame([
            'refundsAvailable' => false,
            'fieldTypes' => [],
        ], $admin->getConfig());
    }

    public function testWithMoneyContextsAWebhookCanListenToRefunds(): void
    {
        $admin = new NotificationAdmin(PaymentProfiles::of(new InMemoryFormPaymentSettings()), self::noFieldTypes());

        self::assertTrue($admin->getConfig()['refundsAvailable']);
    }

    private static function noFieldTypes(): ConditionFieldTypes
    {
        return new ConditionFieldTypes(new FieldTypeRegistry(new ServiceLocator([])));
    }
}
