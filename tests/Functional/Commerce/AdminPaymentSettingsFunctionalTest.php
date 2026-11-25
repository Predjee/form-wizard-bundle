<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * The payment fields reach the form admin API through the Commerce admin section, not the form itself.
 */
final class AdminPaymentSettingsFunctionalTest extends FunctionalTestCase
{
    public function testPaymentSettingsRoundTripThroughTheAdminApi(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Paid',
            'paymentMode' => 'required',
            'paymentProvider' => 'test',
            'currency' => 'USD',
            'fixedAmount' => '12,5',
            'discountCodesEnabled' => true,
            'showReceipt' => true,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);

        $this->client->request('GET', '/admin/api/fw/forms/' . $id);
        $form = $this->json();
        self::assertSame('required', $form['paymentMode']);
        self::assertSame('test', $form['paymentProvider']);
        self::assertSame('USD', $form['currency']);
        self::assertIsString($form['fixedAmount']);
        self::assertSame(12.5, (float) $form['fixedAmount']);
        self::assertTrue($form['discountCodesEnabled']);
        self::assertTrue($form['showReceipt']);
        self::assertArrayNotHasKey('sections', $form);

        $stored = $this->em->find(FormPaymentSettings::class, [
            'form' => $id,
        ]);
        self::assertInstanceOf(FormPaymentSettings::class, $stored);
        self::assertSame(PaymentMode::Required, $stored->getSettings()->getPaymentMode());
    }

    public function testAPartialSaveKeepsModeCurrencyAndFlags(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Paid',
            'paymentMode' => 'afterward',
            'currency' => 'GBP',
            'discountCodesEnabled' => true,
        ]);
        $id = $this->json()['id'];
        self::assertIsString($id);

        $this->send('PUT', '/admin/api/fw/forms/' . $id, [
            'title' => 'Renamed',
            'paymentMode' => 'unknown',
            'currency' => 'euro',
        ]);
        self::assertResponseIsSuccessful();
        $form = $this->json();

        self::assertSame('Renamed', $form['title']);
        self::assertSame('afterward', $form['paymentMode']);
        self::assertSame('GBP', $form['currency']);
        self::assertTrue($form['discountCodesEnabled']);
    }

    public function testAnInvalidFixedAmountIsRejectedWithAReadableMessage(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Paid',
            'fixedAmount' => 'ten',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('fixedAmount must be numeric', $this->json()['message']);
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
