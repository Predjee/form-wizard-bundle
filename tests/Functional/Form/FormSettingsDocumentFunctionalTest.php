<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * The form *Settings* tab on the settings document (ADR 024): every setting the document lists is read, saved
 * unchanged and refused with the name of its field.
 */
final class FormSettingsDocumentFunctionalTest extends FunctionalTestCase
{
    private const array SETTINGS = [
        'title' => 'Every setting',
        'locale' => 'default',
        'limitRegistrations' => true,
        'maxRegistrations' => 40,
        'closeOnDate' => true,
        'openUntil' => '2030-01-01T10:00:00',
        'closedMessage' => '<p>Registration is closed.</p>',
        'successTitle' => 'Thank you',
        'successText' => '<p>See you there.</p>',
        'redirectAfterSending' => true,
        'successLink' => [
            'provider' => 'external',
            'href' => 'https://example.com/thanks',
        ],
        'showSummary' => true,
        'retentionMonths' => '24',
        'captchaEnabled' => true,
        'renderVariant' => 'inline',
        'submitLabel' => 'Sign up',
        'webhooks' => [[
            'type' => 'webhook',
            'url' => 'https://example.com/hook',
            'events' => ['submission.completed'],
        ]],
    ];

    public function testEverySettingIsReadAndSavedUnchanged(): void
    {
        $this->send('POST', '/admin/api/hive/forms', self::SETTINGS);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $created = $this->json();
        $id = $created['id'];
        self::assertIsString($id);

        $fields = $this->settingNames();
        self::assertSame([], array_values(array_diff($fields, array_keys($created))), 'A setting on the document is not in the resource.');
        foreach (self::SETTINGS as $name => $value) {
            if ($name !== 'webhooks') {
                self::assertEquals($value, $created[$name], \sprintf('"%s" is not stored as sent.', $name));
            }
        }

        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        $before = $this->json();
        $this->send('PUT', '/admin/api/hive/forms/' . $id, $before);
        self::assertResponseIsSuccessful();
        $after = $this->json();

        self::assertSame(self::only($before, $fields), self::only($after, $fields));
        self::assertSame($before['_summaries'], $after['_summaries']);
    }

    public function testARefusedSettingNamesItsField(): void
    {
        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Refused',
        ]);
        $form = $this->json();
        self::assertIsString($form['id']);

        $this->send('PUT', '/admin/api/hive/forms/' . $form['id'], [
            ...$form,
            'webhooks' => [[
                'type' => 'webhook',
                'url' => 'http://127.0.0.1/hook',
                'events' => ['submission.completed'],
            ]],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('webhooks', $this->json()['property']);
    }

    /**
     * @return list<string>
     */
    private function settingNames(): array
    {
        $this->client->request('GET', '/admin/api/hive/settings-schema/' . FormSettingsTab::formKey(FormSettingsTab::SETTINGS));
        self::assertResponseIsSuccessful();
        $sections = $this->json()['sections'];
        self::assertIsArray($sections);

        $names = [];
        foreach ($sections as $section) {
            self::assertIsArray($section);
            self::assertIsArray($section['fields']);
            foreach ($section['fields'] as $field) {
                self::assertIsArray($field);
                self::assertIsString($field['name']);
                $names[] = $field['name'];
            }
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $resource
     * @param list<string> $names
     *
     * @return array<string, mixed>
     */
    private static function only(array $resource, array $names): array
    {
        return array_intersect_key($resource, array_flip($names));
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
