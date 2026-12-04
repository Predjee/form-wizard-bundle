<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * Per-form permissions on discount codes and series (FW-970b): one limited to a denied form is out of reach.
 */
final class DiscountCodeFormPermissionFunctionalTest extends FunctionalTestCase
{
    public function testListsLeaveOutCodesAndSeriesLimitedToADeniedForm(): void
    {
        $this->createCodes();
        $this->securityChecker()->denyObject('form-a');

        $this->request('GET', '/admin/api/fw/discount-codes');
        self::assertResponseIsSuccessful();
        self::assertSame(['EVERYWHERE', 'FORM-B'], $this->column('fw_discount_codes', 'code'));

        $this->request('GET', '/admin/api/fw/discount-code-series');
        self::assertResponseIsSuccessful();
        self::assertSame(['Series B'], $this->column('fw_discount_code_series', 'name'));
    }

    public function testWithoutFormPermissionsEveryCodeIsListed(): void
    {
        $this->createCodes();

        $this->request('GET', '/admin/api/fw/discount-codes');

        self::assertSame(['EVERYWHERE', 'FORM-A', 'FORM-B'], $this->column('fw_discount_codes', 'code'));
    }

    #[DataProvider('formAEndpoints')]
    public function testEndpointsOfACodeOrSeriesLimitedToADeniedFormAreForbidden(string $method, string $path): void
    {
        $this->createCodes();
        $this->securityChecker()->denyObject('form-a');

        $this->request($method, $path);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function formAEndpoints(): iterable
    {
        yield 'code detail' => ['GET', '/admin/api/fw/discount-codes/code-a'];
        yield 'code update' => ['PUT', '/admin/api/fw/discount-codes/code-a'];
        yield 'code deletion' => ['DELETE', '/admin/api/fw/discount-codes/code-a'];
        yield 'series detail' => ['GET', '/admin/api/fw/discount-code-series/series-a'];
        yield 'series update' => ['PUT', '/admin/api/fw/discount-code-series/series-a'];
        yield 'series deletion' => ['DELETE', '/admin/api/fw/discount-code-series/series-a'];
        yield 'series codes' => ['GET', '/admin/api/fw/discount-codes?series=series-a'];
        yield 'series download' => ['GET', '/admin/api/fw/discount-code-series/series-a/download'];
    }

    public function testACodeCannotBeLimitedToADeniedForm(): void
    {
        $this->createCodes();
        $this->securityChecker()->denyObject('form-a');

        $this->request('POST', '/admin/api/fw/discount-codes', [
            'code' => 'NEW',
            'type' => 'fixed',
            'value' => '5.00',
            'forms' => ['form-a'],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->request('PUT', '/admin/api/fw/discount-codes/code-b', [
            'code' => 'FORM-B',
            'type' => 'fixed',
            'value' => '5.00',
            'forms' => ['form-b', 'form-a'],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->request('POST', '/admin/api/fw/discount-code-series', [
            'name' => 'New',
            'type' => 'fixed',
            'value' => '5.00',
            'count' => 1,
            'forms' => ['form-a'],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testCodesForOtherFormsOrEveryFormStayReachable(): void
    {
        $this->createCodes();
        $this->securityChecker()->denyObject('form-a');

        $this->request('GET', '/admin/api/fw/discount-codes/code-all');
        self::assertResponseIsSuccessful();

        $this->request('GET', '/admin/api/fw/discount-codes/code-b');
        self::assertResponseIsSuccessful();

        $this->request('GET', '/admin/api/fw/discount-code-series/series-b');
        self::assertResponseIsSuccessful();
    }

    private function createCodes(): void
    {
        $this->client->disableReboot();

        foreach (['a', 'b'] as $key) {
            $form = new WizardForm('form-' . $key);
            $form->setTitle('Form ' . $key);
            $this->em->persist($form);
            $this->em->persist(new DiscountCode('code-' . $key)->setCode('FORM-' . $key)->setValue(500)->setForms(['form-' . $key]));
            $series = new DiscountCodeSeries('series-' . $key)->setName('Series ' . strtoupper($key))->setValue(500)->setForms(['form-' . $key]);
            $this->em->persist($series);
            $this->em->persist(DiscountCode::inSeries($series, 'SERIES-' . $key));
        }
        $this->em->persist(new DiscountCode('code-all')->setCode('EVERYWHERE')->setValue(500));
        $this->em->flush();
    }

    /**
     * @return list<mixed>
     */
    private function column(string $resourceKey, string $column): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $rows = $data['_embedded'][$resourceKey] ?? null;
        self::assertIsArray($rows);
        $values = array_column($rows, $column);
        sort($values);

        return $values;
    }

    private function securityChecker(): TestSecurityChecker
    {
        /** @var TestSecurityChecker $checker */
        $checker = static::getContainer()->get(TestSecurityChecker::class);

        return $checker;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function request(string $method, string $path, array $payload = []): void
    {
        $this->client->request($method, $path, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }
}
