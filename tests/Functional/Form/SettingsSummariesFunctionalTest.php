<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class SettingsSummariesFunctionalTest extends FunctionalTestCase
{
    public function testTheResourceCarriesTheSummaryOfEverySection(): void
    {
        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Summaries',
            'retentionMonths' => '6',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $summaries = $this->json()[FormSettingsSections::SUMMARIES_KEY];
        self::assertIsArray($summaries);
        self::assertSame([
            'key' => 'yiggle_hive.form.settings.privacy.summary',
            'parameters' => [
                'retention' => 'months',
                'months' => 6,
                'captcha' => 'off',
                'siteMonths' => 0,
            ],
        ], $summaries['form.privacy']);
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
