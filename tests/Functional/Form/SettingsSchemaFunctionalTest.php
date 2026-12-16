<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Notification\Application\Webhook\Admin\WebhookAdminKeys;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * The schema the settings document renders from: no setting the resource accepts may be missing, and
 * sections the user may not see are left out.
 */
final class SettingsSchemaFunctionalTest extends FunctionalTestCase
{
    /**
     * Fields that show something and hold no value of their own. Sections also read values that are not fields:
     * flags for conditions and keys older API clients still send.
     */
    private const array DISPLAY_TYPES = ['hive_view_link', 'hive_tax_rates', 'hive_invoice_number_preview'];

    protected function setUp(): void
    {
        parent::setUp();
        // The in-memory database lives as long as the kernel.
        $this->client->disableReboot();
    }

    #[DataProvider('tabs')]
    public function testEverySettingOfATabIsAFieldInPositionOrder(string $tab): void
    {
        $schema = $this->schema(FormSettingsTab::formKey($tab));

        $sections = $this->sections()->forTab($tab);
        self::assertSame(
            array_map(static fn (FormSettingsSectionInterface $section): string => $section::key(), $sections),
            array_column($schema['sections'], 'key'),
        );
        $this->client->request('POST', '/admin/api/hive/forms', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'title' => 'Schema',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $read = array_keys($this->json());
        $saved = [];
        foreach ($sections as $section) {
            $saved = [...$saved, ...$section::payloadKeys()];
        }
        $fields = self::valueFields($schema);
        self::assertNotSame([], $fields);
        foreach ($fields as $name) {
            self::assertContains($name, $read, \sprintf('"%s" is shown without a value.', $name));
            self::assertContains($name, $saved, \sprintf('"%s" is shown but never saved.', $name));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function tabs(): iterable
    {
        yield 'settings' => [FormSettingsTab::SETTINGS];
        yield 'emails' => [FormSettingsTab::EMAILS];
        yield 'payment' => [FormSettingsTab::PAYMENT];
    }

    public function testASectionTheUserMayNotSeeIsLeftOut(): void
    {
        $this->securityChecker()->deny(WebhookAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);

        $schema = $this->schema(FormSettingsTab::formKey(FormSettingsTab::SETTINGS));

        self::assertNotContains('webhook.webhooks', array_column($schema['sections'], 'key'));
        self::assertNotContains('webhooks', self::fieldNames($schema));
    }

    public function testFormTabsNeedViewOnForms(): void
    {
        $this->securityChecker()->deny(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW);

        $this->client->request('GET', '/admin/api/hive/settings-schema/' . FormSettingsTab::formKey(FormSettingsTab::SETTINGS));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testTheShopSettingsListEverySettingTheResourceHolds(): void
    {
        $schema = $this->schema(OrderingAdminKeys::FORM_SHOP_SETTINGS);

        $this->client->request('GET', '/admin/api/hive/shop-settings/shop');
        self::assertResponseIsSuccessful();
        $resource = $this->json();

        foreach ($schema['sections'] as $section) {
            self::assertIsString($section['title']);
        }
        foreach (self::valueFields($schema) as $name) {
            self::assertArrayHasKey($name, $resource, \sprintf('"%s" is not in the shop settings resource.', $name));
        }
    }

    public function testTheShopSettingsAskForTaxDetailsOnlyWhereTheSellersTaxNeedsThem(): void
    {
        $schema = $this->schema(OrderingAdminKeys::FORM_SHOP_SETTINGS);

        self::assertSame('taxStatus == "charged"', self::field($schema, 'taxNumber')['visibleCondition']);
        self::assertSame('country in regionCountries', self::field($schema, 'subdivision')['visibleCondition']);
        self::assertStringContainsString('buyers != "consumers" || formsSellToBusinesses == true', (string) self::field($schema, 'checkVatNumbers')['visibleCondition']);
    }

    public function testChoicesFromAServiceAreResolved(): void
    {
        $country = self::field($this->schema(OrderingAdminKeys::FORM_SHOP_SETTINGS), 'country');

        self::assertIsArray($country['options']['values']);
        self::assertNotSame([], $country['options']['values']);
        self::assertArrayHasKey('name', $country['options']['values'][0]);
    }

    public function testAnUnknownScreenIsNotFound(): void
    {
        $this->expectLoggedErrors('/NotFoundHttpException/');
        $this->client->request('GET', '/admin/api/hive/settings-schema/no_such_screen');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @return array{screen: string, sections: list<array<string, mixed>>}
     */
    private function schema(string $screen): array
    {
        $this->client->request('GET', '/admin/api/hive/settings-schema/' . $screen);
        self::assertResponseIsSuccessful();
        $schema = $this->json();
        self::assertSame($screen, $schema['screen']);
        self::assertIsList($schema['sections']);

        /** @var array{screen: string, sections: list<array<string, mixed>>} $schema */
        return $schema;
    }

    /**
     * @param array{sections: list<array<string, mixed>>} $schema
     *
     * @return list<string>
     */
    private static function fieldNames(array $schema): array
    {
        $names = [];
        foreach ($schema['sections'] as $section) {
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
     * @param array{sections: list<array<string, mixed>>} $schema
     *
     * @return list<string>
     */
    private static function valueFields(array $schema): array
    {
        $names = [];
        foreach ($schema['sections'] as $section) {
            self::assertIsArray($section['fields']);
            foreach ($section['fields'] as $field) {
                self::assertIsArray($field);
                if (! \in_array($field['type'], self::DISPLAY_TYPES, true)) {
                    self::assertIsString($field['name']);
                    $names[] = $field['name'];
                }
            }
        }

        return $names;
    }

    /**
     * @param array{sections: list<array<string, mixed>>} $schema
     *
     * @return array<string, mixed>
     */
    private static function field(array $schema, string $name): array
    {
        foreach ($schema['sections'] as $section) {
            self::assertIsArray($section['fields']);
            foreach ($section['fields'] as $field) {
                self::assertIsArray($field);
                if ($field['name'] === $name) {
                    /** @var array<string, mixed> $field */
                    return $field;
                }
            }
        }

        self::fail(\sprintf('No field "%s".', $name));
    }

    private function sections(): FormSettingsSections
    {
        $sections = self::getContainer()->get(FormSettingsSections::class);
        self::assertInstanceOf(FormSettingsSections::class, $sections);

        return $sections;
    }

    private function securityChecker(): TestSecurityChecker
    {
        $checker = self::getContainer()->get(TestSecurityChecker::class);
        self::assertInstanceOf(TestSecurityChecker::class, $checker);

        return $checker;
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
