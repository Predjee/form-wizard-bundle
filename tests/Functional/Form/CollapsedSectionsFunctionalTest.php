<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * Collapsed settings sections (ADR 017) send their toggle and keep their stored values while closed.
 */
final class CollapsedSectionsFunctionalTest extends FunctionalTestCase
{
    public function testSavingWithAClosedSectionKeepsItsStoredValues(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Collapsed',
            'retentionMonths' => '24',
            'captchaEnabled' => true,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $form = $this->json();
        $id = $form['id'];
        self::assertIsString($id);

        $this->send('PUT', '/admin/api/fw/forms/' . $id, [
            ...$form,
            'title' => 'Renamed',
            FormSettingsSections::toggleName('form.privacy') => false,
        ]);

        self::assertResponseIsSuccessful();
        $form = $this->json();
        self::assertSame('Renamed', $form['title']);
        self::assertSame('24', $form['retentionMonths']);
        self::assertTrue($form['captchaEnabled']);
        self::assertArrayNotHasKey(FormSettingsSections::toggleName('form.privacy'), $form);
    }

    public function testTheResourceCarriesTheSummaryOfEverySection(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Summaries',
            'retentionMonths' => '6',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $summaries = $this->json()[FormSettingsSections::SUMMARIES_KEY];
        self::assertIsArray($summaries);
        self::assertSame([
            'key' => 'yiggle_form_wizard.form.settings.privacy.summary',
            'parameters' => [
                'retention' => 'months',
                'months' => 6,
                'captcha' => 'off',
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
