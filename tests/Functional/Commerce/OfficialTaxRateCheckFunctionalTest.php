<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Commerce;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSetupCheck;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSetupIssue;
use Yiggle\Hive\Commerce\Application\Monitoring\TaxRateCheckSignalProvider;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialRateType;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRate;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRateSourceInterface;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateEntry;
use Yiggle\Hive\Commerce\Domain\Model\TaxRateFinding;
use Yiggle\Hive\Processing\Application\Monitoring\Signal;
use Yiggle\Hive\Processing\Application\Monitoring\SignalStatus;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Commerce\FakeOfficialTaxRates;

/**
 * The weekly check of the official VAT rates: it stores what differs, the shop settings show it and an administrator
 * takes a standard rate over; a source that fails changes nothing.
 */
final class OfficialTaxRateCheckFunctionalTest extends FunctionalTestCase
{
    private const string URI = '/admin/api/hive/shop-settings/shop/tax-rates';

    private ?FakeOfficialTaxRates $fake = null;

    public function testAnAnnouncedStandardRateIsShownAndCanBeTakenOver(): void
    {
        $next = new \DateTimeImmutable('first day of january next year');
        $this->source([
            new OfficialTaxRate('NL', OfficialRateType::Standard, 2100, new \DateTimeImmutable('2012-10-01')),
            new OfficialTaxRate('NL', OfficialRateType::Standard, 2200, $next),
            new OfficialTaxRate('NL', OfficialRateType::Reduced, 900, new \DateTimeImmutable('2019-01-01'), 'FOODSTUFFS'),
        ]);

        self::assertSame(Command::SUCCESS, $this->runCheck());
        self::assertCount(1, $this->em->getRepository(TaxRateFinding::class)->findAll());
        self::assertSame(SignalStatus::Warning, $this->signal()->status);
        self::assertEquals([ShopSetupIssue::officialRatesDiffer(1)], $this->setupIssues());

        $this->client->request('GET', self::URI);
        $finding = $this->json()['findings'][0];
        self::assertSame([
            'country' => 'NL',
            'category' => 'standard',
            'kind' => 'standard_differs',
            'appliesOn' => $next->format('Y-m-d'),
            'official' => ['22'],
            'yours' => '21',
            'canBeAdded' => true,
        ], array_intersect_key($finding, array_flip(['country', 'category', 'kind', 'appliesOn', 'official', 'yours', 'canBeAdded'])));

        $this->client->request('POST', self::URI, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'country' => 'NL',
            'category' => 'standard',
            'rate' => '22',
            'validFrom' => $finding['startsOn'],
        ], \JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame([], $this->json()['findings']);
        $entry = $this->em->getRepository(TaxRateEntry::class)->findOneBy([]);
        self::assertInstanceOf(TaxRateEntry::class, $entry);
        self::assertSame([TaxCategory::Standard, 2200, $next->format('Y-m-d')], [$entry->getCategory(), $entry->getRateBasisPoints(), $entry->getValidFrom()->format('Y-m-d')]);
        self::assertSame(SignalStatus::Ok, $this->signal()->status);
        self::assertSame([], $this->setupIssues());
    }

    public function testRunningTheCheckAgainKeepsTheFindingItAlreadyHas(): void
    {
        $this->source([new OfficialTaxRate('NL', OfficialRateType::Standard, 2200, new \DateTimeImmutable('2012-10-01'))]);
        $this->runCheck();
        $first = $this->em->getRepository(TaxRateFinding::class)->findAll();

        $this->runCheck();
        $this->em->clear();

        self::assertSame(array_map(static fn (TaxRateFinding $finding): ?int => $finding->getId(), $first), array_map(
            static fn (TaxRateFinding $finding): ?int => $finding->getId(),
            $this->em->getRepository(TaxRateFinding::class)->findAll(),
        ));
    }

    public function testASourceThatFailsChangesNothing(): void
    {
        $this->source([new OfficialTaxRate('NL', OfficialRateType::Standard, 2200, new \DateTimeImmutable('2012-10-01'))]);
        $this->runCheck();

        $this->source(null);
        $this->expectOutputString('[error] Official VAT rates could not be read; findings stay as they were: The fake source is down.' . \PHP_EOL);
        self::assertSame(Command::FAILURE, $this->runCheck());

        self::assertCount(1, $this->em->getRepository(TaxRateFinding::class)->findAll());
        self::assertSame(SignalStatus::Error, $this->signal()->status);
        self::assertSame([], $this->em->getRepository(TaxRateEntry::class)->findAll());
    }

    public function testAnotherCountryCannotBeOutsideTheEu(): void
    {
        $this->client->request('POST', self::URI, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'country' => 'US',
            'category' => 'standard',
            'rate' => '10',
            'validFrom' => new \DateTimeImmutable('tomorrow')->format('Y-m-d'),
        ], \JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('country', $this->json()['property']);
    }

    /**
     * @param list<OfficialTaxRate>|null $rates null for a source that cannot be reached
     */
    private function source(?array $rates): void
    {
        $this->fake ??= new FakeOfficialTaxRates();
        $this->fake->rates = $rates;
        if (! self::getContainer()->initialized(OfficialTaxRateSourceInterface::class)) {
            self::getContainer()->set(OfficialTaxRateSourceInterface::class, $this->fake);
        }
    }

    private function runCheck(): int
    {
        $this->client->disableReboot();
        $kernel = $this->client->getKernel();

        return new CommandTester(new Application($kernel)->find('yiggle:hive:tax-rates:check'))->execute([]);
    }

    /**
     * @return list<ShopSetupIssue>
     */
    private function setupIssues(): array
    {
        $check = self::getContainer()->get(ShopSetupCheck::class);
        self::assertInstanceOf(ShopSetupCheck::class, $check);

        return array_values(array_filter($check->issues(), static fn (ShopSetupIssue $issue): bool => $issue->type === ShopSetupIssue::OFFICIAL_RATES_DIFFER));
    }

    private function signal(): Signal
    {
        $provider = self::getContainer()->get(TaxRateCheckSignalProvider::class);
        self::assertInstanceOf(TaxRateCheckSignalProvider::class, $provider);

        return $provider->signals(new \DateTimeImmutable())[0];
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
