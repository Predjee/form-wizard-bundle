<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Discount;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountCodeSeries;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * The one admin list of single codes and code series.
 */
final class DiscountListFunctionalTest extends FunctionalTestCase
{
    private string $seriesCodeId = '';

    public function testListsSingleCodesAndSeriesButNotTheCodesOfASeries(): void
    {
        $this->createDiscounts();

        $data = $this->list('');

        self::assertSame(5, $data['total']);
        self::assertSame(['EVERYWHERE', 'FORM-A', 'FORM-B', 'Series A', 'Series B'], self::column($data, 'name'));
        self::assertSame(['code', 'code', 'code', 'series', 'series'], self::column($data, 'kind'));
    }

    public function testSearchFindsCodesSeriesByNameAndTheSeriesOfACode(): void
    {
        $this->createDiscounts();

        self::assertSame(['FORM-A', 'FORM-B'], self::column($this->list('form'), 'name'));
        self::assertSame(['Series B'], self::column($this->list('series b'), 'name'));
        self::assertSame(['Series A'], self::column($this->list('series-a'), 'name'));
    }

    public function testLeavesOutDiscountsLimitedToADeniedForm(): void
    {
        $this->createDiscounts();
        $this->securityChecker()->denyObject('form-a');

        self::assertSame(['EVERYWHERE', 'FORM-B', 'Series B'], self::column($this->list(''), 'name'));
    }

    public function testPagesOverBothKindsTogether(): void
    {
        $this->createDiscounts();

        $data = $this->list('', 3, 2);

        self::assertSame(5, $data['total']);
        self::assertSame(3, $data['pages']);
        self::assertCount(1, self::rows($data));
    }

    public function testDetailTellsTheKindOfASingleCodeOrSeriesOnly(): void
    {
        $this->createDiscounts();
        $this->expectLoggedErrors('/NotFoundHttpException/');

        $this->request('GET', '/admin/api/hive/discounts/code-b');
        self::assertSame('code', $this->json()['kind']);

        $this->request('GET', '/admin/api/hive/discounts/series-b');
        self::assertSame('series', $this->json()['kind']);

        $this->request('GET', '/admin/api/hive/discounts/' . $this->seriesCodeId);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testDeletesEitherKindWithinFormPermissions(): void
    {
        $this->createDiscounts();
        $this->securityChecker()->denyObject('form-a');

        $this->request('DELETE', '/admin/api/hive/discounts/series-a');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->request('DELETE', '/admin/api/hive/discounts/code-b');
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->request('DELETE', '/admin/api/hive/discounts/series-b');
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->em->clear();
        self::assertNull($this->em->find(DiscountCode::class, 'code-b'));
        self::assertNull($this->em->find(DiscountCodeSeries::class, 'series-b'));
        self::assertSame(['EVERYWHERE'], self::column($this->list(''), 'name'));
    }

    private function createDiscounts(): void
    {
        $this->client->disableReboot();

        foreach (['a', 'b'] as $key) {
            $form = new Form('form-' . $key);
            $form->rename('Form ' . $key);
            $this->em->persist($form);
            $this->em->persist(new DiscountCode('code-' . $key)->changeCode('FORM-' . $key)->changeValue(500)->restrictToForms(['form-' . $key]));
            $series = new DiscountCodeSeries('series-' . $key)->rename('Series ' . strtoupper($key))->changeValue(500)->restrictToForms(['form-' . $key]);
            $this->em->persist($series);
            $code = DiscountCode::inSeries($series, 'SERIES-' . $key);
            $this->em->persist($code);
            $this->seriesCodeId = $code->getUuid();
        }
        $this->em->persist(new DiscountCode('code-all')->changeCode('EVERYWHERE')->changeValue(500));
        $this->em->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function list(string $search, int $page = 1, int $limit = 20): array
    {
        $this->request('GET', '/admin/api/hive/discounts?' . http_build_query([
            'search' => $search,
            'page' => $page,
            'limit' => $limit,
        ]));
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(array $data): array
    {
        $embedded = $data['_embedded'] ?? null;
        self::assertIsArray($embedded);
        $rows = $embedded['hive_discounts'] ?? null;
        self::assertIsArray($rows);

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<mixed>
     */
    private static function column(array $data, string $column): array
    {
        $values = array_column(self::rows($data), $column);
        sort($values);

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }

    private function securityChecker(): TestSecurityChecker
    {
        /** @var TestSecurityChecker $checker */
        $checker = static::getContainer()->get(TestSecurityChecker::class);

        return $checker;
    }

    private function request(string $method, string $path): void
    {
        $this->client->request($method, $path, server: [
            'CONTENT_TYPE' => 'application/json',
        ]);
    }
}
