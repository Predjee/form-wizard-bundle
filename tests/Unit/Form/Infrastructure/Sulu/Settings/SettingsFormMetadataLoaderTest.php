<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SchemaMetadataProvider;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\SchemaMetadata\PropertyMetadataMapperRegistry;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\FormSchema;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAdvancedSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormGeneralSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SettingsFormMetadataLoader;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\CostCenterSection;
use Yiggle\FormWizardBundle\Tests\Support\Form\FixedSettingsAccess;
use Yiggle\FormWizardBundle\Tests\Support\Webhook\InMemoryWebhookAttempts;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings\WebhooksSection;

final class SettingsFormMetadataLoaderTest extends TestCase
{
    public function testSectionsFollowTheirPositionWithHostSectionsInBetween(): void
    {
        $form = $this->load('fw_form_settings', new CostCenterSection(), new WebhooksSection(new InMemoryWebhookAttempts()), new FormPrivacySection(), new FormGeneralSection(), new FormAdvancedSection(), new FormRegisteringSection(), new FormAfterSendingSection());

        self::assertInstanceOf(FormMetadata::class, $form);
        self::assertSame('fw_form_settings', $form->getKey());
        self::assertSame(
            ['general', 'registering', 'after_sending', 'privacy', 'advanced', 'webhooks', 'cost_center'],
            array_keys($form->getItems()),
        );
    }

    public function testAnUnavailableSectionIsLeftOut(): void
    {
        $form = $this->load('fw_form_settings', new FormPrivacySection(), new StubSection(available: false));

        self::assertInstanceOf(FormMetadata::class, $form);
        self::assertSame('yiggle_form_wizard.form.settings.privacy.title', $form->getItems()['privacy']->getLabel('en'));
    }

    public function testATabWithoutAvailableSectionsFallsThroughToOtherLoaders(): void
    {
        self::assertNull($this->load('fw_form_payment', new FormPrivacySection(), new StubSection(available: false, tab: 'payment')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherKeys(): iterable
    {
        yield 'add form' => ['fw_form_add'];
        yield 'builder' => ['fw_form_steps'];
        yield 'other bundle' => ['page'];
        yield 'bare prefix' => ['fw_form_'];
    }

    #[DataProvider('otherKeys')]
    public function testFormsThatAreNoSettingsTabAreNotAnswered(string $key): void
    {
        self::assertNull($this->load($key, new FormPrivacySection(), new CostCenterSection()));
    }

    public function testAHostTabIsServedUnderItsOwnKey(): void
    {
        $form = $this->load('fw_form_billing', new FormPrivacySection(), new StubSection(tab: 'billing'));

        self::assertInstanceOf(FormMetadata::class, $form);
        self::assertSame(['privacy'], array_keys($form->getItems()));
    }

    public function testACollapsedSectionStartsWithItsToggleAndShowsItsFieldsOnlyWhileOpen(): void
    {
        $form = $this->load('fw_form_settings', new FormPrivacySection(), new FormGeneralSection());

        self::assertInstanceOf(FormMetadata::class, $form);
        $privacy = $form->getItems()['privacy'];
        self::assertInstanceOf(SectionMetadata::class, $privacy);
        self::assertSame(['_open_form_privacy', 'retentionMonths', 'captchaEnabled'], array_keys($privacy->getItems()));

        $toggle = $privacy->getItems()['_open_form_privacy'];
        self::assertInstanceOf(FieldMetadata::class, $toggle);
        self::assertSame(SettingsMetadataFactory::TOGGLE_TYPE, $toggle->getType());
        self::assertNull($toggle->getVisibleCondition());
        self::assertNull($toggle->getDisabledCondition());
        self::assertSame('form.privacy', $toggle->getOptions()['section']->getValue());
        self::assertSame('_open_form_privacy == true', $privacy->getItems()['retentionMonths']->getVisibleCondition());
        self::assertSame(SettingsMetadataFactory::disabledFor('form.privacy'), $privacy->getItems()['retentionMonths']->getDisabledCondition());
    }

    public function testAnOpenSectionHasNoToggle(): void
    {
        $form = $this->load('fw_form_settings', new FormGeneralSection());

        self::assertInstanceOf(FormMetadata::class, $form);
        $types = array_map(static fn (FieldMetadata $field): string => $field->getType(), $form->getFlatFieldMetadata());
        self::assertNotContains(SettingsMetadataFactory::TOGGLE_TYPE, $types);
    }

    public function testTwoSectionsWithTheSameNameOnOneTabFail(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Two settings sections on the "settings" tab are named "privacy"');
        $this->load('fw_form_settings', new FormPrivacySection(), new StubSection());
    }

    private function load(string $key, FormSettingsSectionInterface ...$sections): ?FormMetadata
    {
        $loader = new SettingsFormMetadataLoader(
            new FormSettingsSections(new FixedSettingsAccess(), $sections),
            new SettingsMetadataFactory(new IdentityTranslator()),
            new FormSchema(new SchemaMetadataProvider(new PropertyMetadataMapperRegistry(new ServiceLocator([])))),
        );

        return $loader->getMetadata($key, 'en');
    }
}
