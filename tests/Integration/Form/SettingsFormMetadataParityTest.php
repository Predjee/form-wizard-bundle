<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SchemaMetadataProvider;
use Sulu\Bundle\AdminBundle\Metadata\SchemaMetadata\PropertyMetadataMapperRegistry;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\AdminConditionParser;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\FormWizardBundle\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\FormSchema;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAdvancedSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormGeneralSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SettingsFormMetadataLoader;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\AdminMailSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\CustomerMailSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\MailBrandingSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\MailSenderSection;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Support\Form\FixedSettingsAccess;
use Yiggle\FormWizardBundle\Tests\Support\Form\FormMetadataSnapshot;
use Yiggle\FormWizardBundle\Tests\Support\Webhook\InMemoryWebhookAttempts;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings\WebhooksSection;

/**
 * ADR 016: the settings tabs built from sections match the XML they replaced (fixtures captured from
 * fw_form_details.xml, fw_form_email.xml and fw_form_payment.xml with the mail visitors applied). Since FW-945 the
 * webhooks are one card field instead of a block list; since FW-953 they are the last section of the settings tab and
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
        yield 'settings' => ['fw_form_settings', 'settings.json'];
        yield 'emails' => ['fw_form_emails', 'emails.json'];
        yield 'payment' => ['fw_form_payment', 'payment.json'];
    }

    #[DataProvider('tabs')]
    public function testTabMatchesTheXmlItReplaced(string $formKey, string $fixture): void
    {
        $expected = json_decode((string) file_get_contents(self::FIXTURES . '/' . $fixture), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame($expected, $this->withoutReadOnly($this->snapshot($this->loader(commerce: true)->getMetadata($formKey, 'en'))));
    }

    public function testEveryFieldIsDisabledWhenItsSectionIsReadOnly(): void
    {
        $settings = $this->loader(commerce: true)->getMetadata('fw_form_settings', 'en');
        self::assertInstanceOf(FormMetadata::class, $settings);

        self::assertSame(
            SettingsMetadataFactory::disabledFor(WebhooksSection::key()),
            $settings->getFlatFieldMetadata()['webhooks']->getDisabledCondition(),
        );
    }

    public function testEverySectionIsHiddenWhenTheUserMayNotSeeIt(): void
    {
        $settings = $this->loader(commerce: true)->getMetadata('fw_form_settings', 'en');
        self::assertInstanceOf(FormMetadata::class, $settings);

        self::assertSame(
            SettingsMetadataFactory::visibleFor(WebhooksSection::key()),
            $settings->getItems()['webhooks']->getVisibleCondition(),
        );
    }

    public function testTheIntegrationsTabIsNoLongerServed(): void
    {
        self::assertNull($this->loader(commerce: true)->getMetadata('fw_form_integrations', 'en'));
    }

    public function testWithoutCommerceNoPaymentPartIsLeft(): void
    {
        $loader = $this->loader(commerce: false);

        self::assertNull($loader->getMetadata('fw_form_payment', 'en'));

        $emails = $loader->getMetadata('fw_form_emails', 'en');
        self::assertInstanceOf(FormMetadata::class, $emails);
        $names = array_keys($emails->getFlatFieldMetadata());
        self::assertArrayNotHasKey('payment_mails', $emails->getItems());
        self::assertNotContains('includeReceiptInAdminMail', $names);
        self::assertNotContains('includeReceiptInCustomerMail', $names);
        self::assertContains('includeFormCopyInCustomerMail', $names);
    }

    public function testTheSchemaKeepsTheTitleRequired(): void
    {
        $settings = $this->loader(commerce: true)->getMetadata('fw_form_settings', 'en');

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
     * The read-only (FW-947) and hidden (FW-953) conditions are the intended differences from the XML.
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

    private function loader(bool $commerce): SettingsFormMetadataLoader
    {
        $translator = new IdentityTranslator();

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
        $feature = new CommerceFeature($commerce);
        $conditionFieldTypes = new ConditionFieldTypes(new WizardFieldTypeRegistry(new ServiceLocator([])));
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
            new AdminMailSection($conditionFieldTypes, $feature, new AdminConditionParser(), Validation::createValidator()),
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
            new PaymentSection($payment),
        ];
    }
}
