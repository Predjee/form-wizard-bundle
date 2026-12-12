<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Tax;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\Email;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceMode;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Activity\ShopSettingsModifiedActivityEvent;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Shared\Domain\Tax\TaxScheme;
use Yiggle\Hive\Tax\Application\Regime\TaxLine;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;
use Yiggle\Hive\Tax\Domain\Model\CustomerTaxProfile;
use Yiggle\Hive\Tax\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\Hive\Tests\Support\Shared\RecordingDomainEventCollector;

/**
 * The VAT rates of the shop settings and the shop setup check: new rates from a date, entries in
 * force that stay, rates outside 0–100% refused, every change logged and alerted, and the check on the overview.
 */
final class ShopSettingsTaxRatesFunctionalTest extends FunctionalTestCase
{
    private const string SETTINGS = '/admin/api/hive/shop-settings/shop';

    private const string URI = self::SETTINGS . '/tax-rates';

    private const string WARNING = 'yiggle_hive.form.overview.warnings.shop.';

    public function testTheRatesOfTheSellerCountryAreShownWithTheirSource(): void
    {
        $this->send('GET', self::URI);

        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame('NL', $data['country']);
        self::assertTrue($data['canEdit']);
        self::assertSame(['standard', 'reduced'], array_column($data['categories'], 'category'));
        self::assertSame([
            'id' => null,
            'rate' => '21',
            'since' => '2012-10-01',
            'setByYou' => false,
            'removable' => false,
        ], $data['categories'][0]['current']);
    }

    public function testARateTypeTheCountryHasNoRateForCanBeAdded(): void
    {
        $this->send('GET', self::URI);
        self::assertSame([
            [
                'category' => 'standard',
                'suggestion' => '21',
            ],
            [
                'category' => 'reduced',
                'suggestion' => '9',
            ],
            [
                'category' => 'reduced_2',
                'suggestion' => null,
            ],
        ], $this->json()['types']);

        $this->send('POST', self::URI, [
            'category' => 'reduced_2',
            'rate' => '5',
            'validFrom' => $this->day('today'),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $data = $this->json();
        self::assertSame(['standard', 'reduced', 'reduced_2'], array_column($data['categories'], 'category'));
        self::assertSame('5', $data['categories'][2]['current']['rate']);
        self::assertTrue($data['categories'][2]['current']['setByYou']);
        self::assertSame('5', $data['types'][2]['suggestion']);
        self::assertSame(TaxCategory::SecondReduced, $this->entries()[0]->getCategory());
    }

    public function testASellerOutsideTheEuChargesTheirOwnRatesWithoutEuRules(): void
    {
        $this->send('PUT', self::SETTINGS, [
            'country' => 'US',
            'subdivision' => 'NY',
            'taxNumber' => '12-3456789',
        ]);
        self::assertResponseIsSuccessful();

        $this->send('POST', self::URI, [
            'category' => 'standard',
            'rate' => '8.875',
            'validFrom' => $this->day('today'),
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame('8.875', $this->json()['categories'][0]['current']['rate']);

        $quoter = self::getContainer()->get(TaxQuoter::class);
        self::assertInstanceOf(TaxQuoter::class, $quoter);
        $decision = $quoter->quote(new CustomerTaxProfile('DE', true), [
            new TaxLine('ticket', TaxCategory::Standard, SupplyKind::Digital, 10000, false),
        ])->decisionFor('ticket');

        self::assertSame([88750, 'US-NY', TaxScheme::Origin], [$decision->ratePpm, $decision->jurisdiction->code(), $decision->scheme]);
    }

    public function testANewRateFromADateIsStoredLoggedAndAlerted(): void
    {
        $this->send('PUT', self::SETTINGS, [
            'invoiceEmail' => 'invoices@example.org',
        ]);
        $this->forgetSentMails();
        $from = $this->day('+90 days');

        $this->send('POST', self::URI, [
            'category' => 'reduced',
            'rate' => '9,5',
            'validFrom' => $from,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $reduced = $this->json()['categories'][1];
        self::assertSame('9', $reduced['current']['rate']);
        self::assertSame('9.5', $reduced['upcoming'][0]['rate']);
        self::assertSame($from, $reduced['upcoming'][0]['since']);
        self::assertTrue($reduced['upcoming'][0]['setByYou']);
        self::assertTrue($reduced['upcoming'][0]['removable']);

        $entry = $this->entries()[0];
        self::assertSame(95000, $entry->getRatePpm());
        self::assertSame('NL', $entry->getCountry());

        self::assertSame([
            'changes' => [
                'taxRate' => [
                    'old' => null,
                    'new' => 'NL reduced 9.5% from ' . $from,
                ],
            ],
        ], $this->lastActivity()->getEventPayload());

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'invoices@example.org');
        self::assertEmailTextBodyContains($email, 'A tax rate');
        self::assertEmailTextBodyNotContains($email, '9.5');
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidRates')]
    public function testInvalidRatesAreRefusedWithTheFieldNamed(array $payload, string $property): void
    {
        $this->send('POST', self::URI, $payload + [
            'category' => 'standard',
            'rate' => '21',
            'validFrom' => $this->day('+10 days'),
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($property, $this->json()['property']);
        self::assertSame([], $this->entries());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidRates(): iterable
    {
        yield 'over 100%' => [[
            'rate' => '100.01',
        ], 'rate'];
        yield 'negative' => [[
            'rate' => '-1',
        ], 'rate'];
        yield 'five decimals' => [[
            'rate' => '5.55555',
        ], 'rate'];
        yield 'no number' => [[
            'rate' => 'twenty',
        ], 'rate'];
        yield 'a category without a rate' => [[
            'category' => 'zero',
        ], 'category'];
        yield 'an unknown category' => [[
            'category' => 'luxury',
        ], 'category'];
        yield 'a start date in the past' => [[
            'validFrom' => '2020-01-01',
        ], 'validFrom'];
        yield 'no real date' => [[
            'validFrom' => '2027-02-30',
        ], 'validFrom'];
    }

    public function testARateInForceCannotBeRemoved(): void
    {
        $this->send('POST', self::URI, [
            'category' => 'standard',
            'rate' => '20',
            'validFrom' => $this->day('today'),
        ]);
        $id = $this->entries()[0]->getId();

        $this->send('DELETE', self::URI . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('id', $this->json()['property']);
        self::assertCount(1, $this->entries());
    }

    public function testAFutureRateCanBeRemovedAndTheRemovalIsLogged(): void
    {
        $this->send('POST', self::URI, [
            'category' => 'standard',
            'rate' => '22',
            'validFrom' => $this->day('+30 days'),
        ]);
        $id = $this->entries()[0]->getId();

        $this->send('DELETE', self::URI . '/' . $id);

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->json()['categories'][0]['upcoming']);
        self::assertSame([], $this->entries());
        self::assertNull($this->lastActivity()->getEventPayload()['changes']['taxRate']['new']);
    }

    public function testAnUnknownRateIsNotFound(): void
    {
        $this->client->catchExceptions(false);
        $this->expectException(NotFoundHttpException::class);

        $this->send('DELETE', self::URI . '/999');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function deniedRequests(): iterable
    {
        yield 'reading without view' => ['GET', '', PermissionTypes::VIEW];
        yield 'adding without edit' => ['POST', '', PermissionTypes::EDIT];
        yield 'removing without edit' => ['DELETE', '/1', PermissionTypes::EDIT];
    }

    #[DataProvider('deniedRequests')]
    public function testTheShopSettingsPermissionIsRequired(string $method, string $path, string $permission): void
    {
        $this->securityChecker()->deny(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, $permission);

        $this->send($method, self::URI . $path, $method === 'POST' ? [
            'category' => 'standard',
            'rate' => '22',
            'validFrom' => $this->day('+30 days'),
        ] : null);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame([], $this->entries());
    }

    public function testThePaymentFormOverviewNamesTheShopSetupIssues(): void
    {
        $paying = $this->createForm([
            'paymentMode' => 'online',
            'currency' => 'EUR',
            'fixedAmount' => '15',
        ]);
        $free = $this->createForm();
        $this->send('POST', self::URI, [
            'category' => 'standard',
            'rate' => '20',
            'validFrom' => $this->day('today'),
        ]);

        self::assertSame([], $this->shopWarnings($paying), 'Without invoices or VAT on its prices a paying form needs no shop details.');
        $this->sendInvoicesWithVat($paying);

        $warnings = $this->shopWarnings($paying);
        self::assertSame([self::WARNING . 'missing_details', self::WARNING . 'rate_overridden'], array_column($warnings, 'key'));
        self::assertSame('shop_settings', $warnings[0]['tab']);
        self::assertSame('business', $warnings[0]['section']);
        self::assertSame(7, $warnings[0]['parameters']['count']);
        self::assertSame('tax', $warnings[1]['section']);
        self::assertSame([
            'category' => 'standard',
            'rate' => '20',
            'other' => '21',
        ], $warnings[1]['parameters']);

        self::assertSame([], $this->shopWarnings($free));

        $this->securityChecker()->deny(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::VIEW);
        self::assertSame([], $this->shopWarnings($paying));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function shopWarnings(string $formId): array
    {
        $this->send('GET', '/admin/api/hive/forms/' . $formId . '/overview');
        self::assertResponseIsSuccessful();
        $warnings = $this->json()['warnings'];
        self::assertIsArray($warnings);

        return array_values(array_filter($warnings, static fn (array $warning): bool => str_starts_with($warning['key'], self::WARNING)));
    }

    private function sendInvoicesWithVat(string $formId): void
    {
        $form = $this->em->getRepository(Form::class)->find($formId);
        self::assertInstanceOf(Form::class, $form);
        $step = new Step('tickets');
        $step->retitle('Tickets');
        $form->addStep($step);
        $field = new Field('ticket-field');
        $field->rename('ticket');
        $field->relabel('Ticket');
        $field->changeType('number');
        $field->configure([
            'taxCategory' => TaxCategory::Standard->value,
        ]);
        $step->addStepField(new StepField($step, $field));
        $this->em->persist($field);
        $payment = $this->em->getRepository(FormPaymentSettings::class)->findOneBy([
            'form' => $form,
        ]);
        self::assertInstanceOf(FormPaymentSettings::class, $payment);
        $payment->change($payment->getSettings()->withInvoiceMode(InvoiceMode::OnPayment));
        $this->em->flush();
        $this->em->clear();
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function createForm(array $settings = []): string
    {
        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Shop setup',
            ...$settings,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);

        return $id;
    }

    private function day(string $modifier): string
    {
        return new \DateTimeImmutable($modifier)->format('Y-m-d');
    }

    /**
     * @return list<TaxRateEntry>
     */
    private function entries(): array
    {
        $this->em->clear();

        return $this->em->getRepository(TaxRateEntry::class)->findAll();
    }

    private function lastActivity(): ShopSettingsModifiedActivityEvent
    {
        $events = array_values(array_filter(
            $this->collector()->collected,
            static fn (object $event): bool => $event instanceof ShopSettingsModifiedActivityEvent,
        ));
        self::assertNotSame([], $events);

        return $events[\count($events) - 1];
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
