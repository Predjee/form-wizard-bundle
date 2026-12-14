<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Ordering;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\Email;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Ordering\Domain\Model\Buyers;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Activity\ShopSettingsModifiedActivityEvent;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Shared\Domain\Tax\TaxJurisdiction;
use Yiggle\Hive\Tax\Application\SellerTaxProfileInterface;
use Yiggle\Hive\Tax\Domain\Model\SalesRegion;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\Hive\Tests\Support\Shared\RecordingDomainEventCollector;

/**
 * The shop settings in the admin: their own permission, server-side checks of every value, the invoice
 * number preview, the activity log and the alert to the invoice address.
 */
final class ShopSettingsAdminFunctionalTest extends FunctionalTestCase
{
    private const string URI = '/admin/api/hive/shop-settings/shop';

    public function testBeforeTheFirstSaveTheDutchSellerChargingVatIsShown(): void
    {
        $this->send('GET', self::URI);

        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame('NL', $data['country']);
        self::assertSame('charged', $data['taxStatus']);
        self::assertSame([], $data['_readOnly']);
        self::assertSame('yiggle_hive.commerce.shop_settings.invoices.summary', $data['_summaries']['invoices']['key']);
        self::assertSame(date('Y') . '-00001', $data['_summaries']['invoices']['parameters']['number']);
        self::assertSame(7, $data['_summaries']['business']['parameters']['missing']);
        self::assertFalse($data['invoicesInUse']);
    }

    public function testTheDocumentSaysWhetherAnyFormSendsInvoices(): void
    {
        $form = new Form('invoicing');
        $form->rename('Invoicing');
        $this->em->persist($form);
        $settings = new FormPaymentSettings($form, new PaymentSettings(paymentMode: PaymentMode::Offline));
        $this->em->persist($settings);
        $this->em->flush();

        $this->send('GET', self::URI);
        self::assertFalse($this->json()['invoicesInUse']);

        $settings->change($settings->getSettings()->withInvoiceMode(InvoiceMode::OnPayment));
        $this->em->flush();
        $this->send('GET', self::URI);
        self::assertTrue($this->json()['invoicesInUse'], 'A form paid in cash or by transfer sends invoices too.');
    }

    public function testWhoBuysAndWhereAreStoredForEveryForm(): void
    {
        $this->send('GET', self::URI);
        self::assertSame(['consumers', 'home_country'], [$this->json()['buyers'], $this->json()['salesRegion']]);

        $this->send('PUT', self::URI, [
            'buyers' => 'consumers_and_businesses',
            'salesRegion' => 'abroad',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame(['consumers_and_businesses', 'abroad'], [$this->json()['buyers'], $this->json()['salesRegion']]);
        $stored = $this->stored();
        self::assertNotNull($stored);
        self::assertSame([Buyers::ConsumersAndBusinesses, SalesRegion::Abroad], [$stored->getBuyers(), $stored->getSalesRegion()]);

        $this->send('PUT', self::URI, [
            'buyers' => 'everyone',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testTheCrossBorderQuestionsAreAskedOnceAFormHasItsOwnCustomersAbroad(): void
    {
        $form = new Form('downloads');
        $form->rename('Downloads');
        $this->em->persist($form);
        $settings = new FormPaymentSettings($form, new PaymentSettings(fixedAmount: '10.00'));
        $this->em->persist($settings);
        $this->em->flush();

        $this->send('GET', self::URI);
        self::assertSame([false, null, []], [$this->json()['formsSellAbroad'], $this->json()['euThreshold'], $this->json()['vatRegistrations']]);

        $settings->change($settings->getSettings()->withOwnCustomers(Buyers::Consumers, SalesRegion::Abroad));
        $this->em->flush();
        $this->send('GET', self::URI);
        self::assertTrue($this->json()['formsSellAbroad']);

        $this->send('PUT', self::URI, [
            'euThreshold' => 'above',
            'vatRegistrations' => ['NO', 'GB'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('above', $this->json()['euThreshold']);
        self::assertTrue($this->stored()?->isAboveEuThreshold());
        self::assertSame(['GB', 'NO'], $this->json()['vatRegistrations']);
        self::assertSame(['GB', 'NO'], array_map(static fn (TaxJurisdiction $registration): string => $registration->code(), $this->seller()->registrations()));
    }

    public function testVatNumbersCanBeCheckedOnceAFormHasItsOwnBusinessBuyers(): void
    {
        $form = new Form('trade');
        $form->rename('Trade');
        $this->em->persist($form);
        $settings = new FormPaymentSettings($form, new PaymentSettings(fixedAmount: '10.00'));
        $this->em->persist($settings);
        $this->em->flush();

        $this->send('GET', self::URI);
        self::assertFalse($this->json()['formsSellToBusinesses']);

        $settings->change($settings->getSettings()->withOwnCustomers(Buyers::Businesses, SalesRegion::HomeCountry));
        $this->em->flush();
        $this->send('GET', self::URI);
        self::assertTrue($this->json()['formsSellToBusinesses']);
    }

    public function testNoBundledRegimeAsksForTheRegionAndHiddenAnswersStayStored(): void
    {
        $this->send('GET', self::URI);
        self::assertSame([], $this->json()['regionCountries']);

        $this->send('PUT', self::URI, [
            'subdivision' => 'NH',
            'taxNumber' => 'NL123456789B01',
            'checkVatNumbers' => true,
        ] + $this->complete());
        self::assertResponseIsSuccessful();

        $this->send('PUT', self::URI, [
            'taxStatus' => 'not_charged',
            'buyers' => 'consumers',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame(['NH', 'NL123456789B01', true], [$this->json()['subdivision'], $this->json()['taxNumber'], $this->json()['checkVatNumbers']]);
    }

    public function testSavingStoresTheSettingsAndTheSellerFollows(): void
    {
        $this->send('PUT', self::URI, [
            'country' => 'BE',
            'taxNumber' => 'BE0123456789',
            'taxStatus' => 'not_charged',
        ] + $this->complete());

        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame('NL91 ABNA 0417 1643 00', $data['iban']);
        self::assertSame('BE0123456789', $data['taxNumber']);
        self::assertSame(0, $data['_summaries']['business']['parameters']['missing']);

        $seller = self::getContainer()->get(SellerTaxProfileInterface::class);
        self::assertInstanceOf(SellerTaxProfileInterface::class, $seller);
        self::assertSame('BE', $seller->getJurisdiction()->code());
        self::assertFalse($seller->chargesTax());
    }

    public function testTheDocumentNamesTheTaxRegimeTheEuQuestionsFollow(): void
    {
        $this->send('GET', self::URI);
        self::assertSame('eu_vat', $this->json()['taxRegime']);

        $this->send('PUT', self::URI, [
            'country' => 'AU',
            'taxNumber' => '51 824 753 556',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('own_rates', $this->json()['taxRegime']);
    }

    public function testTheInvoiceNumberPreviewFollowsTheFormat(): void
    {
        $this->send('PUT', self::URI, [
            'invoicePrefix' => 'INV-',
            'invoiceNumberWithYear' => false,
            'invoiceNumberDigits' => '4',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('INV-0001', $this->json()['_summaries']['invoices']['parameters']['number']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidSettings')]
    public function testInvalidValuesAreRefusedWithTheSettingNamed(array $payload, string $property): void
    {
        $this->send('PUT', self::URI, $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $data = $this->json();
        self::assertSame($property, $data['property']);
        self::assertIsString($data['detail']);
        self::assertNull($this->stored());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'an unknown answer to the EU threshold' => [[
            'euThreshold' => 'maybe',
        ], 'euThreshold'];
        yield 'IBAN with wrong check digits' => [[
            'iban' => 'NL92ABNA0417164300',
        ], 'iban'];
        yield 'VAT number without country code' => [[
            'taxNumber' => '123456789B01',
        ], 'taxNumber'];
        yield 'VAT number of another country' => [[
            'country' => 'NL',
            'taxNumber' => 'DE123456789',
        ], 'taxNumber'];
        yield 'country that does not exist' => [[
            'country' => 'ZZ',
        ], 'country'];
        yield 'invoice address that is not one' => [[
            'invoiceEmail' => 'invoices',
        ], 'invoiceEmail'];
        yield 'payment term over a year' => [[
            'paymentTermDays' => 400,
        ], 'paymentTermDays'];
        yield 'unknown VAT status' => [[
            'taxStatus' => 'sometimes',
        ], 'taxStatus'];
        yield 'markup in the invoice prefix' => [[
            'invoicePrefix' => '<b>',
        ], 'invoicePrefix'];
        yield 'two invoice digits' => [[
            'invoiceNumberDigits' => 2,
        ], 'invoiceNumberDigits'];
        yield 'company name that is too long' => [[
            'companyName' => str_repeat('a', 121),
        ], 'companyName'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function deniedRequests(): iterable
    {
        yield 'reading without view' => ['GET', PermissionTypes::VIEW];
        yield 'saving without view' => ['PUT', PermissionTypes::VIEW];
        yield 'saving without edit' => ['PUT', PermissionTypes::EDIT];
    }

    #[DataProvider('deniedRequests')]
    public function testTheShopSettingsPermissionIsRequired(string $method, string $permission): void
    {
        $this->securityChecker()->deny(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, $permission);

        $this->send($method, self::URI, $method === 'PUT' ? $this->complete() : null);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertNull($this->stored());
    }

    public function testWhoMayOnlyViewGetsEverySectionReadOnly(): void
    {
        $this->securityChecker()->deny(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::EDIT);

        $this->send('GET', self::URI);

        self::assertResponseIsSuccessful();
        self::assertSame(['business', 'tax', 'invoices'], $this->json()['_readOnly']);
    }

    public function testEveryChangeIsLoggedWithItsOldAndNewValue(): void
    {
        $this->send('PUT', self::URI, $this->complete());
        $this->forgetSentMails();
        $this->send('PUT', self::URI, [
            'iban' => 'DE89 3704 0044 0532 0130 00',
            'city' => 'Utrecht',
        ]);

        $events = array_values(array_filter(
            $this->collector()->collected,
            static fn (object $event): bool => $event instanceof ShopSettingsModifiedActivityEvent,
        ));
        self::assertCount(2, $events);
        self::assertSame('shop', $events[1]->getResourceId());
        self::assertSame(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, $events[1]->getResourceSecurityContext());
        self::assertSame([
            'changes' => [
                'city' => [
                    'old' => 'Amsterdam',
                    'new' => 'Utrecht',
                ],
                'iban' => [
                    'old' => 'NL91ABNA0417164300',
                    'new' => 'DE89370400440532013000',
                ],
            ],
        ], $events[1]->getEventPayload());
    }

    public function testASaveWithoutChangesIsNotLogged(): void
    {
        $this->send('PUT', self::URI, $this->complete());
        $this->send('PUT', self::URI, $this->complete());

        self::assertCount(1, array_filter(
            $this->collector()->collected,
            static fn (object $event): bool => $event instanceof ShopSettingsModifiedActivityEvent,
        ));
    }

    /**
     * The settings document sends back what it read: every setting it lists survives that unchanged, without an alert.
     */
    public function testEverySettingOnTheDocumentRoundTripsUnchanged(): void
    {
        $this->send('PUT', self::URI, [
            ...$this->complete(),
            'checkVatNumbers' => true,
            'euThreshold' => 'above',
            'invoicePrefix' => 'YG-',
            'invoiceNumberDigits' => 6,
        ]);
        $this->client->request('GET', '/admin/api/hive/settings-schema/' . OrderingAdminKeys::FORM_SHOP_SETTINGS);
        $names = [];
        foreach ($this->json()['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if (! \in_array($field['type'], ['hive_tax_rates', 'hive_invoice_number_preview'], true)) {
                    $names[] = $field['name'];
                }
            }
        }
        $this->send('GET', self::URI);
        $before = $this->json();
        self::assertSame([], array_values(array_diff($names, array_keys($before))));
        $events = \count($this->collector()->collected);

        $this->send('PUT', self::URI, $before);
        self::assertResponseIsSuccessful();

        self::assertSame(array_intersect_key($before, array_flip($names)), array_intersect_key($this->json(), array_flip($names)));
        self::assertCount($events, $this->collector()->collected);
    }

    public function testChangingTheBankAccountAlertsTheInvoiceAddressWithoutTheNewValue(): void
    {
        $this->send('PUT', self::URI, $this->complete());
        $this->forgetSentMails();
        $this->send('PUT', self::URI, [
            'iban' => 'DE89370400440532013000',
        ]);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'invoices@example.org');
        self::assertEmailTextBodyContains($email, 'Bank account (IBAN)');
        self::assertEmailTextBodyNotContains($email, 'DE89');
    }

    public function testMovingTheInvoiceAddressAlertsTheOldAndTheNewAddress(): void
    {
        $this->send('PUT', self::URI, $this->complete());
        $this->forgetSentMails();
        $this->send('PUT', self::URI, [
            'invoiceEmail' => 'elsewhere@example.org',
        ]);

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(['invoices@example.org', 'elsewhere@example.org'], array_map(
            static fn (\Symfony\Component\Mime\Address $address): string => $address->getAddress(),
            $email->getTo(),
        ));
    }

    public function testAChangeElsewhereSendsNoAlert(): void
    {
        $this->send('PUT', self::URI, $this->complete());
        $this->forgetSentMails();
        $this->send('PUT', self::URI, [
            'city' => 'Utrecht',
            'paymentTermDays' => 30,
        ]);

        self::assertEmailCount(0);
    }

    /**
     * @return array<string, mixed>
     */
    private function complete(): array
    {
        return [
            'companyName' => 'Yiggle B.V.',
            'address' => 'Damrak 1',
            'postalCode' => '1012 LG',
            'city' => 'Amsterdam',
            'country' => 'NL',
            'taxNumber' => 'NL123456789B01',
            'chamberOfCommerceNumber' => '12345678',
            'iban' => 'NL91 ABNA 0417 1643 00',
            'invoiceEmail' => 'invoices@example.org',
            'paymentTermDays' => 14,
            'taxStatus' => 'charged',
        ];
    }

    private function seller(): SellerTaxProfileInterface
    {
        $seller = self::getContainer()->get(SellerTaxProfileInterface::class);
        self::assertInstanceOf(SellerTaxProfileInterface::class, $seller);

        return $seller;
    }

    private function stored(): ?ShopSettings
    {
        $this->em->clear();

        return $this->em->find(ShopSettings::class, ShopSettings::ID);
    }

    private function securityChecker(): TestSecurityChecker
    {
        $checker = self::getContainer()->get(TestSecurityChecker::class);
        self::assertInstanceOf(TestSecurityChecker::class, $checker);

        return $checker;
    }

    private function collector(): RecordingDomainEventCollector
    {
        $collector = self::getContainer()->get(RecordingDomainEventCollector::class);
        self::assertInstanceOf(RecordingDomainEventCollector::class, $collector);

        return $collector;
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    private function send(string $method, string $uri, ?array $payload = null): void
    {
        $this->client->disableReboot();
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload === null ? null : json_encode($payload, \JSON_THROW_ON_ERROR));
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

    /**
     * With the reboot disabled, Symfony 8 keeps the mails of earlier requests in its logger; count only what follows.
     */
    private function forgetSentMails(): void
    {
        $logger = self::getContainer()->get('mailer.message_logger_listener');
        self::assertInstanceOf(MessageLoggerListener::class, $logger);
        $logger->reset();
    }
}
