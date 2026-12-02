<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Admin\CommerceAdmin;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

/**
 * FW-944: payment settings have their own tab, owned by Commerce, and keep the payload of the form resource.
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
        $settings = $this->propertyNames('fw_form_details.xml');
        $payment = $this->propertyNames('fw_form_payment.xml');

        self::assertSame([], array_values(array_intersect(self::PAYMENT_PROPERTIES, $settings)));
        self::assertSame([], array_values(array_diff(self::PAYMENT_PROPERTIES, $payment)));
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

        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Paid',
        ]);
        $form = $this->json();
        $id = $form['id'];
        self::assertIsString($id);

        $this->send('PUT', '/admin/api/fw/forms/' . $id, array_replace($form, $payment));
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/api/fw/forms/' . $id);
        $stored = $this->json();
        foreach ($payment as $key => $value) {
            $actual = $key === 'fixedAmount' ? (float) $stored[$key] : $stored[$key];
            self::assertSame($key === 'fixedAmount' ? 15.0 : $value, $actual, $key);
        }
    }

    private function containerWithSulu(bool $commerce): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.debug', false);
        $builder->setParameter('kernel.environment', 'prod');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', \dirname(__DIR__, 3));
        $builder->setParameter('kernel.bundles', []);
        $builder->setParameter('kernel.bundles_metadata', []);

        $extension = new YiggleFormWizardBundle()->getContainerExtension();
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
     * @return list<string>
     */
    private function propertyNames(string $file): array
    {
        $xml = simplexml_load_file(\dirname(__DIR__, 3) . '/config/forms/' . $file);
        self::assertNotFalse($xml);
        $xml->registerXPathNamespace('s', 'http://schemas.sulu.io/template/template');
        $properties = $xml->xpath('//s:property/@name');
        self::assertIsArray($properties);

        return array_values(array_map(static fn (\SimpleXMLElement $name): string => (string) $name, $properties));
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
