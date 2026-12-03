<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * Series of single-use discount codes in the admin (FW-957): writes over the message bus, the codes per series and
 * the download for a mail merge.
 */
final class DiscountCodeSeriesAdminFunctionalTest extends FunctionalTestCase
{
    public function testCreatingASeriesGeneratesItsCodesInOneSave(): void
    {
        $this->send('POST', '/admin/api/fw/discount-code-series', $this->series() + [
            'count' => 25,
            'prefix' => 'mem-',
            'codeLength' => 9,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $data = $this->json();
        self::assertSame('Members', $data['name']);
        self::assertSame('MEM-', $data['prefix']);
        self::assertSame('25 codes: 0 used, 25 left', $data['usage']);

        $codes = $this->codesOf((string) $data['id']);
        self::assertCount(25, $codes);
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^MEM-[A-Z2-9]{9}$/', $code->getCode());
            self::assertTrue($code->isSingleUse());
        }
    }

    public function testListShowsCodesUsedAndLeft(): void
    {
        $series = $this->storedSeries(3);
        $this->em->getConnection()->executeStatement('UPDATE fw_discount_codes SET uses = 1 WHERE code = ?', ['MEMBER-1']);

        $this->send('GET', '/admin/api/fw/discount-code-series');

        $rows = $this->json()['_embedded']['fw_discount_code_series'] ?? null;
        self::assertIsArray($rows);
        self::assertSame([
            'id' => $series->getUuid(),
            'name' => 'Members',
            'discount' => '€ 5,00',
            'validUntil' => null,
            'codes' => 3,
            'used' => 1,
            'left' => 2,
            'active' => true,
        ], $rows[0]);
    }

    public function testSeriesCodesStayOutOfTheSingleCodesListAndAreListedPerSeries(): void
    {
        $series = $this->storedSeries(2);
        $this->em->persist(new DiscountCode()->setCode('SPRING')->setValue(10));
        $this->em->flush();

        $this->send('GET', '/admin/api/fw/discount-codes');
        self::assertSame(['SPRING'], array_column($this->json()['_embedded']['fw_discount_codes'] ?? [], 'code'));

        $this->send('GET', '/admin/api/fw/discount-codes?series=' . $series->getUuid());
        $rows = $this->json()['_embedded']['fw_discount_codes'] ?? [];
        self::assertSame(['MEMBER-1', 'MEMBER-2'], array_column($rows, 'code'));
        self::assertSame([
            'id' => $rows[0]['id'],
            'code' => 'MEMBER-1',
            'used' => false,
            'usedOn' => null,
            'active' => true,
        ], $rows[0]);
    }

    public function testChangingTheSeriesAppliesToItsCodesAndAddsCodes(): void
    {
        $series = $this->storedSeries(2);

        $this->send('PUT', '/admin/api/fw/discount-code-series/' . $series->getUuid(), [
            'name' => 'Members',
            'type' => 'percentage',
            'value' => '20',
            'active' => false,
            'addCodes' => 3,
        ]);

        self::assertResponseIsSuccessful();
        $codes = $this->codesOf($series->getUuid());
        self::assertCount(5, $codes);
        foreach ($codes as $code) {
            self::assertSame(DiscountType::Percentage, $code->getType());
            self::assertSame(20, $code->getValue());
            self::assertFalse($code->isActive());
        }
    }

    public function testOneCodeOfASeriesIsSwitchedOffOnItsOwn(): void
    {
        $series = $this->storedSeries(2);
        [$first, $second] = $this->codesOf($series->getUuid());

        $this->send('PUT', '/admin/api/fw/discount-codes/' . $first->getUuid(), [
            'code' => 'CHANGED',
            'value' => '99',
            'active' => false,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('Members', $this->json()['seriesName']);
        [$first, $second] = $this->codesOf($series->getUuid());
        self::assertSame('MEMBER-1', $first->getCode());
        self::assertSame(500, $first->getValue());
        self::assertFalse($first->isActive());
        self::assertTrue($second->isActive());
    }

    public function testDownloadContainsEveryCodeWithItsUsedState(): void
    {
        $series = $this->storedSeries(2);
        $this->em->getConnection()->executeStatement('UPDATE fw_discount_codes SET uses = 1 WHERE code = ?', ['MEMBER-2']);

        $this->client->disableReboot();
        ob_start();
        $this->client->request('GET', '/admin/api/fw/discount-code-series/' . $series->getUuid() . '/download');
        $content = ob_get_clean() . $this->client->getInternalResponse()->getContent();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('attachment; filename=codes_members_', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $path = tempnam(sys_get_temp_dir(), 'fw');
        file_put_contents($path, $content);
        $sheet = $this->sheetText($path);
        unlink($path);
        self::assertStringContainsString('MEMBER-1', $sheet);
        self::assertStringContainsString('MEMBER-2', $sheet);
        self::assertStringContainsString('Used', $sheet);
    }

    public function testDeletingASeriesDeletesItsCodes(): void
    {
        $series = $this->storedSeries(2);

        $this->send('DELETE', '/admin/api/fw/discount-code-series/' . $series->getUuid());

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->em->clear();
        self::assertNull($this->em->find(DiscountCodeSeries::class, $series->getUuid()));
        self::assertSame([], $this->em->getRepository(DiscountCode::class)->findAll());
    }

    public function testTooManyCodesAreRefusedAndNothingIsWritten(): void
    {
        $this->client->catchExceptions(false);
        try {
            $this->send('POST', '/admin/api/fw/discount-code-series', $this->series() + [
                'count' => 10001,
            ]);
            self::fail('More codes than the limit must be refused.');
        } catch (BadRequestHttpException $exception) {
            self::assertSame('Enter a number of codes from 1 to 10000.', $exception->getMessage());
        }

        $this->em->clear();
        self::assertSame([], $this->em->getRepository(DiscountCodeSeries::class)->findAll());
        self::assertSame([], $this->em->getRepository(DiscountCode::class)->findAll());
    }

    public function testShortCodesAreRefused(): void
    {
        $this->client->catchExceptions(false);
        $this->expectException(BadRequestHttpException::class);

        $this->send('POST', '/admin/api/fw/discount-code-series', $this->series() + [
            'count' => 1,
            'codeLength' => 8,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function series(): array
    {
        return [
            'name' => 'Members',
            'type' => 'fixed',
            'value' => '5',
        ];
    }

    private function storedSeries(int $codes): DiscountCodeSeries
    {
        $series = new DiscountCodeSeries()->setName('Members')->setType(DiscountType::Fixed)->setValue(500);
        $this->em->persist($series);
        for ($i = 1; $i <= $codes; ++$i) {
            $this->em->persist($series->newCode('MEMBER-' . $i));
        }
        $this->em->flush();

        return $series;
    }

    /**
     * @return list<DiscountCode>
     */
    private function codesOf(string $seriesUuid): array
    {
        $this->em->clear();

        /** @var list<DiscountCode> */
        return $this->em->getRepository(DiscountCode::class)->findBy([
            'series' => $seriesUuid,
        ], [
            'code' => 'ASC',
        ]);
    }

    private function sheetText(string $path): string
    {
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $text = '';
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $text .= (string) $zip->getFromIndex($i);
        }
        $zip->close();

        return $text;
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
}
