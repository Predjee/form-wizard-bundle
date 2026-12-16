<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SchemaMetadataProvider;
use Sulu\Bundle\AdminBundle\Metadata\SchemaMetadata\PropertyMetadataMapperRegistry;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\Hive\Form\Application\Admin\AdminConditionParser;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormSchema;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormAdvancedSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormGeneralSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SettingsFormMetadataLoader;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;
use Yiggle\Hive\Notification\Application\Mail\Template\MailVariableBuilder;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\AdminMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\CancellationMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\CustomerMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailBrandingSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailSenderSection;
use Yiggle\Hive\Notification\Infrastructure\Webhook\Sulu\Settings\WebhooksSection;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentSection;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\Hive\Tests\Support\Form\FixedSettingsAccess;
use Yiggle\Hive\Tests\Support\Form\FormMetadataSnapshot;
use Yiggle\Hive\Tests\Support\Notification\InMemoryWebhookAttempts;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;
use Yiggle\Hive\Tests\Support\Submission\FieldValueMappers;
use Yiggle\Hive\Tests\Support\Translation\StrictTranslator;

/**
 * The settings tabs built from sections match the XML they replaced (fixtures captured from the details, emails
 * and payment form XML with the mail visitors applied). Since the webhook cards the
 * webhooks are one card field instead of a block list; they are the last section of the settings tab and
 * the payment mails moved from the emails tab to the payment tab.
 */
final class SettingsFormMetadataParityTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/SettingsMetadata';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tabs(): iterable
    {
        yield 'settings' => ['hive_form_settings', 'settings.json'];
        yield 'emails' => ['hive_form_emails', 'emails.json'];
        yield 'payment' => ['hive_form_payment', 'payment.json'];
    }

    public function testEveryLabelOfEveryTabIsTranslated(): void
    {
        StrictTranslator::forget();
        foreach (StrictTranslator::LOCALES as $locale) {
            foreach (self::tabs() as [$formKey]) {
                $this->loader(true, StrictTranslator::ofBundle())->getMetadata($formKey, $locale);
                $this->loader(false, StrictTranslator::ofBundle())->getMetadata($formKey, $locale);
            }
        }

        self::assertSame([], StrictTranslator::missing());
    }

    #[DataProvider('tabs')]
    public function testTabMatchesTheXmlItReplaced(string $formKey, string $fixture): void
    {
        $actual = $this->withoutReadOnly($this->snapshot($this->loader(commerce: true)->getMetadata($formKey, 'en')));
        if (getenv('UPDATE_SNAPSHOTS') === '1') {
            file_put_contents(self::FIXTURES . '/' . $fixture, json_encode($actual, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) . "\n");
        }
        $expected = json_decode((string) file_get_contents(self::FIXTURES . '/' . $fixture), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame($expected, $this->withoutReadOnly($this->snapshot($this->loader(commerce: true)->getMetadata($formKey, 'en'))));
    }

    public function testEveryFieldIsDisabledWhenItsSectionIsReadOnly(): void
    {
        $settings = $this->loader(commerce: true)->getMetadata('hive_form_settings', 'en');
        self::assertInstanceOf(FormMetadata::class, $settings);

        self::assertSame(
            SettingsMetadataFactory::disabledFor(WebhooksSection::key()),
            $settings->getFlatFieldMetadata()['webhooks']->getDisabledCondition(),
        );
    }

    public function testEverySectionIsHiddenWhenTheUserMayNotSeeIt(): void
    {
        $settings = $this->loader(commerce: true)->getMetadata('hive_form_settings', 'en');
        self::assertInstanceOf(FormMetadata::class, $settings);

        self::assertSame(
            SettingsMetadataFactory::visibleFor(WebhooksSection::key()),
            $settings->getItems()['webhooks']->getVisibleCondition(),
        );
    }

    public function testTheIntegrationsTabIsNoLongerServed(): void
    {
        self::assertNull($this->loader(commerce: true)->getMetadata('hive_form_integrations', 'en'));
    }

    public function testWithoutCommerceNoPaymentPartIsLeft(): void
    {
        $loader = $this->loader(commerce: false);

        self::assertNull($loader->getMetadata('hive_form_payment', 'en'));

        $emails = $loader->getMetadata('hive_form_emails', 'en');
        self::assertInstanceOf(FormMetadata::class, $emails);
        $names = array_keys($emails->getFlatFieldMetadata());
        self::assertArrayNotHasKey('payment_mails', $emails->getItems());
        self::assertNotContains('includeReceiptInAdminMail', $names);
        self::assertNotContains('includeReceiptInCustomerMail', $names);
        self::assertContains('includeFormCopyInCustomerMail', $names);
    }

    public function testTheSchemaKeepsTheTitleRequired(): void
    {
        $settings = $this->loader(commerce: true)->getMetadata('hive_form_settings', 'en');

        self::assertInstanceOf(FormMetadata::class, $settings);
        self::assertContains('title', $settings->getSchema()->toJsonSchema()['required'] ?? []);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function snapshot(?FormMetadata $metadata): array
    {
        self::assertInstanceOf(FormMetadata::class, $metadata);

        return FormMetadataSnapshot::of($metadata);
    }

    /**
     * The read-only and hidden conditions are the intended differences from the XML.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    private function withoutReadOnly(array $items): array
    {
        return array_map(function (array $item): array {
            if (\is_string($item['disabledCondition'] ?? null)) {
                $item['disabledCondition'] = preg_replace('/^\((.*)\) \|\| \(_readOnly && .*\)$|^\(_readOnly && .*\)$/', '$1', $item['disabledCondition']) ?: null;
            }
            if (\is_string($item['visibleCondition'] ?? null) && str_starts_with($item['visibleCondition'], '!(_hidden && ')) {
                $item['visibleCondition'] = null;
            }
            foreach ($item as $key => $value) {
                if (\is_array($value) && array_is_list($value) && $value !== [] && \is_array($value[0])) {
                    $item[$key] = $this->withoutReadOnly($value);
                }
            }

            return $item;
        }, $items);
    }

    private function loader(bool $commerce, TranslatorInterface $translator = new IdentityTranslator()): SettingsFormMetadataLoader
    {

        return new SettingsFormMetadataLoader(
            new FormSettingsSections(new FixedSettingsAccess(), $this->sections($commerce)),
            new SettingsMetadataFactory($translator),
            new FormSchema(new SchemaMetadataProvider(new PropertyMetadataMapperRegistry(new ServiceLocator([])))),
        );
    }

    /**
     * @return list<FormSettingsSectionInterface>
     */
    private function sections(bool $commerce): array
    {
        $feature = $commerce ? PaymentProfiles::of(new InMemoryFormPaymentSettings()) : new NoPaymentProfile();
        $conditionFieldTypes = new ConditionFieldTypes(new FieldTypeRegistry(new ServiceLocator([])));
        $templates = new MailTemplateRegistry([
            'brand' => [
                'label' => 'Brand',
                'html' => 'brand.html.twig',
                'text' => null,
            ],
        ]);

        // Listed out of order on purpose: the loader sorts by position.
        $sections = [
            new WebhooksSection(new InMemoryWebhookAttempts()),
            new FormGeneralSection(),
            new FormRegisteringSection(),
            new FormAdvancedSection(),
            new FormAfterSendingSection(),
            new FormPrivacySection(),
            new MailSenderSection(),
            new CustomerMailSection($conditionFieldTypes, $feature, new AdminConditionParser()),
            new MailBrandingSection($templates),
            new CancellationMailSection(),
            new AdminMailSection($conditionFieldTypes, $feature, new AdminConditionParser(), Validation::createValidator(), new MailVariableBuilder(FieldValueMappers::core(), new IdentityTranslator())),
        ];
        if (! $commerce) {
            return $sections;
        }

        $payment = new InMemoryFormPaymentSettings();

        return [
            ...$sections,
            new PaymentMailsSection(),
            new DiscountCodesSection($payment),
            new PaymentTextsSection(),
            new PaymentSection($payment, PaymentProfiles::charges($payment), $this->createStub(PaymentProviderRegistryInterface::class)),
        ];
    }
}
