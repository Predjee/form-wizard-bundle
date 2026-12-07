<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Commerce;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Bundle\AdminBundle\SuluAdminBundle;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Admin\CommerceAdmin;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\Hive\YiggleHiveBundle;

/**
 * FW-944: payment settings have their own tab, owned by Commerce, and keep the payload of the form resource. FW-953:
 * the payment mails are on it too.
 */
final class PaymentTabFunctionalTest extends FunctionalTestCase
{
    private const array PAYMENT_PROPERTIES = [
        'paymentMode', 'fixedAmount', 'paymentProvider', 'currency', 'showReceipt', 'discountCodesEnabled',
        'paymentPendingTitle', 'paymentPendingText', 'paymentFailedTitle', 'paymentFailedText',
    ];

    #[DataProvider('commerceStates')]
    public function testThePaymentTabIsRegisteredOnlyWithCommerce(bool $commerce): void
    {
        self::assertSame($commerce, $this->containerWithSulu($commerce)->hasDefinition(CommerceAdmin::class));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function commerceStates(): iterable
    {
        yield 'commerce enabled' => [true];
        yield 'commerce disabled' => [false];
    }

    public function testPaymentPropertiesMovedFromSettingsToThePaymentTab(): void
    {
        $settings = $this->propertyNames(FormSettingsTab::SETTINGS);
        $payment = $this->propertyNames(FormSettingsTab::PAYMENT);

        self::assertSame([], array_values(array_intersect(self::PAYMENT_PROPERTIES, $settings)));
        self::assertSame([], array_values(array_diff(self::PAYMENT_PROPERTIES, $payment)));
    }

    public function testPaymentMailsMovedFromEmailsToThePaymentTab(): void
    {
        $mails = ['failedMailEnabled', 'reminderMailEnabled', 'reminderMailAfterHours'];

        self::assertSame([], array_values(array_intersect($mails, $this->propertyNames(FormSettingsTab::EMAILS))));
        self::assertSame([], array_values(array_diff($mails, $this->propertyNames(FormSettingsTab::PAYMENT))));
    }

    public function testSavingThePaymentTabStoresTheSameValuesAsBefore(): void
    {
        $payment = [
            'paymentMode' => 'required',
            'paymentProvider' => 'test',
            'currency' => 'EUR',
            'fixedAmount' => '15',
            'showReceipt' => true,
            'discountCodesEnabled' => true,
            'paymentPendingTitle' => 'One moment',
            'paymentPendingText' => 'We are checking your payment.',
            'paymentFailedTitle' => 'Payment failed',
            'paymentFailedText' => 'Please try again.',
        ];

        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Paid',
        ]);
        $form = $this->json();
        $id = $form['id'];
        self::assertIsString($id);

        $this->send('PUT', '/admin/api/hive/forms/' . $id, array_replace($form, $payment));
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        $stored = $this->json();
        foreach ($payment as $key => $value) {
            $actual = $key === 'fixedAmount' ? (float) $stored[$key] : $stored[$key];
            self::assertSame($key === 'fixedAmount' ? 15.0 : $value, $actual, $key);
        }
    }

    public function testTheInvoiceLinkToTheShopSettingsFollowsTheirPermission(): void
    {
        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Paid',
        ]);
        $id = $this->json()['id'];
        self::assertIsString($id);

        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        self::assertTrue($this->json()['shopSettingsOpen']);

        $checker = self::getContainer()->get(TestSecurityChecker::class);
        self::assertInstanceOf(TestSecurityChecker::class, $checker);
        $checker->deny(CommerceAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::VIEW);
        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        self::assertFalse($this->json()['shopSettingsOpen']);
    }

    private function containerWithSulu(bool $commerce): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.debug', false);
        $builder->setParameter('kernel.environment', 'prod');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', \dirname(__DIR__, 3));
        $builder->setParameter('kernel.bundles', [
            'SuluAdminBundle' => SuluAdminBundle::class,
        ]);
        $builder->setParameter('kernel.bundles_metadata', []);

        $extension = new YiggleHiveBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([[
            'enable_sulu' => true,
            'commerce' => [
                'enabled' => $commerce,
            ],
        ]], $builder);

        return $builder;
    }

    /**
     * Property names of a settings tab as the admin loads it (ADR 016).
     *
     * @return list<string>
     */
    private function propertyNames(string $tab): array
    {
        $sections = self::getContainer()->get(FormSettingsSections::class);
        self::assertInstanceOf(FormSettingsSections::class, $sections);

        $names = [];
        foreach ($sections->forTab($tab) as $section) {
            $names = [...$names, ...$section::payloadKeys()];
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(string $method, string $uri, array $payload): void
    {
        $this->client->disableReboot();
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
