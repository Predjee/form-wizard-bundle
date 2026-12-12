<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Infrastructure\Sulu\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Notification\Application\Mail\Template\MailVariableBuilder;
use Yiggle\Hive\Notification\Infrastructure\Sulu\Admin\NotificationAdmin;
use Yiggle\Hive\Payment\Application\Mail\PaymentMailContextProvider;
use Yiggle\Hive\Pricing\Application\Mail\TotalMailContextProvider;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\InMemorySubmissionPayments;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;
use Yiggle\Hive\Tests\Support\Submission\FieldValueMappers;

final class NotificationAdminTest extends TestCase
{
    public function testWithoutMoneyContextsThePickerOffersTheCoreVariablesAndNoRefunds(): void
    {
        $admin = new NotificationAdmin(new MailVariableBuilder(FieldValueMappers::core(), new IdentityTranslator()), new NoPaymentProfile(), self::noFieldTypes());

        self::assertSame([
            'generalMailVariables' => ['reference', 'date', 'form'],
            'refundsAvailable' => false,
            'fieldTypes' => [],
        ], $admin->getConfig());
    }

    public function testMoneyContextsAddTheirVariablesBeforeTheFormTitle(): void
    {
        $settings = new InMemoryFormPaymentSettings();
        $variables = new MailVariableBuilder(FieldValueMappers::core(), new IdentityTranslator(), [
            new TotalMailContextProvider(),
            new PaymentMailContextProvider(new InMemorySubmissionPayments(), PaymentProfiles::charges($settings), new IdentityTranslator()),
        ]);
        $admin = new NotificationAdmin($variables, PaymentProfiles::of($settings), self::noFieldTypes());

        self::assertSame([
            'generalMailVariables' => ['reference', 'date', 'total', 'payment_status', 'form'],
            'refundsAvailable' => true,
            'fieldTypes' => [],
        ], $admin->getConfig());
    }

    private static function noFieldTypes(): ConditionFieldTypes
    {
        return new ConditionFieldTypes(new FieldTypeRegistry(new ServiceLocator([])));
    }
}
