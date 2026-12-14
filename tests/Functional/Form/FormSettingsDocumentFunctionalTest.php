<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * The form *Settings* and *Emails* tabs on the settings document: every setting the document lists is
 * read, saved unchanged and refused with the name of its field.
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

    private const array MAILS = [
        'title' => 'Every mail setting',
        'steps' => [[
            'id' => '0190a8c4-1111-7000-8000-000000000001',
            'type' => 'step',
            'title' => 'You',
            'fields' => [[
                'type' => 'email',
                'name' => 'email',
                'label' => 'Your email',
                'required' => true,
            ]],
        ]],
        'sendAdminMails' => true,
        'receivers' => [[
            'type' => 'receiver',
            'receiverType' => 'to',
            'email' => 'treasurer@example.com',
            'name' => 'Treasurer',
            'conditions' => null,
        ], [
            'type' => 'receiver',
            'receiverType' => 'cc',
            'email' => 'board@example.com',
            'name' => null,
            'conditions' => null,
        ]],
        'subject' => 'New registration',
        'mailTextAdmin' => '<p>Someone registered.</p>',
        'includeFormCopyInAdminMail' => true,
        'sendCustomerMails' => true,
        'customerEmailToField' => 'email',
        'customerSubject' => 'Thank you',
        'mailTextCustomer' => '<p>We received your form.</p>',
        'customerTextBlocks' => [[
            'type' => 'text_block',
            'text' => '<p>See you soon.</p>',
            'conditions' => null,
        ]],
        'includeFormCopyInCustomerMail' => true,
        'fromEmail' => 'events@example.com',
        'fromName' => 'Events',
        'mailBrandColor' => '#0a7d8c',
        'mailFooterText' => 'Our address',
    ];

    public function testEverySettingIsReadAndSavedUnchanged(): void
    {
        $this->assertRoundTrip(FormSettingsTab::SETTINGS, self::SETTINGS, ['webhooks']);
    }

    public function testEveryMailSettingIsReadAndSavedUnchanged(): void
    {
        $after = $this->assertRoundTrip(FormSettingsTab::EMAILS, self::MAILS, ['steps', 'receivers', 'customerTextBlocks']);

        self::assertSame([
            'key' => 'yiggle_hive.form.email.section_admin_summary',
            'parameters' => [
                'state' => 'on',
                'to' => 'treasurer@example.com',
                'more' => 1,
            ],
        ], $after['_summaries']['mail.admin_mail']);
        self::assertSame([
            'key' => 'yiggle_hive.form.email.section_customer_summary',
            'parameters' => [
                'state' => 'on',
                'field' => 'Your email',
            ],
        ], $after['_summaries']['mail.customer_mail']);
    }

    public function testEveryPaymentSettingIsReadAndSavedUnchanged(): void
    {
        $this->assertRoundTrip(FormSettingsTab::PAYMENT, [
            'title' => 'Every payment setting',
            'paymentMode' => 'online',
            'paymentProvider' => 'test',
            'currency' => 'EUR',
            'showReceipt' => true,
            'customers' => 'own',
            'buyers' => 'consumers_and_businesses',
            'salesRegion' => 'abroad',
            'discountCodesEnabled' => true,
            'paymentPendingTitle' => 'One moment',
            'paymentFailedText' => 'Please try again.',
            'reminderMailEnabled' => true,
            'reminderMailAfterHours' => 48,
        ], []);
    }

    public function testAMailWithoutReceiversSaysSo(): void
    {
        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Nobody',
            'sendCustomerMails' => false,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $summaries = $this->json()['_summaries'];
        self::assertIsArray($summaries);

        self::assertSame('missing', $summaries['mail.admin_mail']['parameters']['state']);
        self::assertSame('off', $summaries['mail.customer_mail']['parameters']['state']);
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

    public function testANewFormFollowsTheShopAndAnUnknownChoiceIsRefused(): void
    {
        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Walk',
            'fixedAmount' => '5',
        ]);
        $form = $this->json();
        self::assertIsString($form['id']);
        self::assertSame(['shop', 'consumers', 'home_country'], [$form['customers'], $form['buyers'], $form['salesRegion']]);

        $this->send('PUT', '/admin/api/hive/forms/' . $form['id'], [
            ...$form,
            'customers' => 'everyone',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('customers', $this->json()['property']);
    }

    public function testASellerWithoutTaxSeesNoCustomerQuestions(): void
    {
        $shop = new ShopSettings();
        $shop->changeTaxStatus(false);
        $this->em->persist($shop);
        $this->em->flush();

        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Walk',
            'fixedAmount' => '5',
        ]);
        $form = $this->json();

        self::assertFalse($form['sellerChargesTax']);
        self::assertIsArray($form['_summaries']);
        self::assertArrayNotHasKey('commerce.customers', $form['_summaries']);
    }

    /**
     * @param array<string, mixed> $settings
     * @param list<string> $notComparedOnCreate rows the server completes with ids and defaults
     *
     * @return array<string, mixed> the resource after the unchanged save
     */
    private function assertRoundTrip(string $tab, array $settings, array $notComparedOnCreate): array
    {
        $this->send('POST', '/admin/api/hive/forms', $settings);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED, (string) $this->client->getResponse()->getContent());
        $created = $this->json();
        $id = $created['id'];
        self::assertIsString($id);

        $fields = $this->settingNames($tab, $id);
        self::assertSame([], array_values(array_diff($fields, array_keys($created))), 'A setting on the document is not in the resource.');
        foreach ($settings as $name => $value) {
            if (! \in_array($name, $notComparedOnCreate, true)) {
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

        return $after;
    }

    /**
     * Names of the fields that hold a value; a link to another screen holds none.
     *
     * @return list<string>
     */
    private function settingNames(string $tab, string $id): array
    {
        $this->client->request('GET', '/admin/api/hive/settings-schema/' . FormSettingsTab::formKey($tab) . '?id=' . $id);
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
                if ($field['type'] !== 'hive_view_link') {
                    $names[] = $field['name'];
                }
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
