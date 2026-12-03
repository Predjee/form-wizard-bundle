<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Admin\Settings;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsAccessDenied;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\MailSenderSection;
use Yiggle\FormWizardBundle\Tests\Support\Form\FixedSettingsAccess;
use Yiggle\FormWizardBundle\Tests\Support\Form\RecordingSettingsSection;
use Yiggle\FormWizardBundle\Tests\Support\Webhook\InMemoryWebhookAttempts;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings\WebhooksSection;

final class FormSettingsSectionsTest extends TestCase
{
    private const string CONTEXT = 'app.secured';

    public function testValuesOfASecuredSectionAreOnlyReadWithView(): void
    {
        $form = new WizardForm('form');

        self::assertSame([
            'secured' => 'stored',
        ], $this->sections(new FixedSettingsAccess())->read($form));
        self::assertSame([], $this->sections(new FixedSettingsAccess(viewable: []))->read($form));
    }

    public function testASecuredSectionIsWrittenWithEdit(): void
    {
        $section = $this->section();

        $this->sections(new FixedSettingsAccess(), $section)->write(new WizardForm('form'), [
            'secured' => 'changed',
        ]);

        self::assertSame('changed', $section->stored);
    }

    public function testUnchangedValuesPassWithoutEditAndAreNotWritten(): void
    {
        $section = $this->section();

        $this->sections(new FixedSettingsAccess(editable: []), $section)->write(new WizardForm('form'), [
            'secured' => 'stored',
            'other' => 'value',
        ]);

        self::assertSame(0, $section->writes);
    }

    public function testAMissingValuePassesWithoutView(): void
    {
        $section = $this->section();

        $this->sections(new FixedSettingsAccess(viewable: []), $section)->write(new WizardForm('form'), []);

        self::assertSame(0, $section->writes);
    }

    public function testAChangedValueIsRefusedWithoutEdit(): void
    {
        $this->expectException(SettingsAccessDenied::class);

        $this->sections(new FixedSettingsAccess(editable: []))->write(new WizardForm('form'), [
            'secured' => 'changed',
        ]);
    }

    public function testAnyValueIsRefusedWithoutView(): void
    {
        $this->expectException(SettingsAccessDenied::class);

        $this->sections(new FixedSettingsAccess(viewable: []))->write(new WizardForm('form'), [
            'secured' => 'stored',
        ]);
    }

    public function testNothingIsReadOnlyForAnEditor(): void
    {
        self::assertSame([], $this->sections(new FixedSettingsAccess())->readOnly());
    }

    public function testASectionWithoutEditIsReadOnly(): void
    {
        self::assertSame(['app.secured'], $this->sections(new FixedSettingsAccess(editable: [FormAdminPermissions::SECURITY_CONTEXT]))->readOnly());
    }

    public function testEverythingIsReadOnlyWithoutFormEdit(): void
    {
        self::assertSame(
            [FormSettingsSections::STEPS, 'app.secured'],
            $this->sections(new FixedSettingsAccess(editable: [self::CONTEXT]))->readOnly(),
        );
    }

    public function testNothingIsHiddenForAViewer(): void
    {
        self::assertSame([], $this->sections(new FixedSettingsAccess(editable: []))->hidden());
    }

    public function testASectionWithoutViewIsHidden(): void
    {
        self::assertSame(['app.secured'], $this->sections(new FixedSettingsAccess(viewable: []))->hidden());
    }

    public function testSummariesOfOneTabInPositionOrderWithoutSectionsThatHaveNone(): void
    {
        $summaries = $this->summarySections(new FixedSettingsAccess())->summaries(new WizardForm('form'), FormSettingsTab::SETTINGS);

        self::assertSame(['form.after_sending', 'form.privacy', 'webhook.webhooks'], array_keys($summaries));
        self::assertSame('yiggle_form_wizard.form.settings.privacy.summary', $summaries['form.privacy']->key);
    }

    public function testSummariesLeaveOutSectionsTheUserMayNotSee(): void
    {
        $summaries = $this->summarySections(new FixedSettingsAccess(viewable: [self::CONTEXT]))->summaries(new WizardForm('form'), FormSettingsTab::SETTINGS);

        self::assertArrayNotHasKey('webhook.webhooks', $summaries);
        self::assertArrayHasKey('form.privacy', $summaries);
    }

    public function testSummariesOfAllTabsWithoutATab(): void
    {
        $summaries = $this->summarySections(new FixedSettingsAccess())->summaries(new WizardForm('form'));

        self::assertSame(['mail.sender', 'form.after_sending', 'form.privacy', 'webhook.webhooks'], array_keys($summaries));
    }

    public function testTheTogglesOfCollapsedSectionsNeverReachASection(): void
    {
        $section = $this->section();
        $this->sections(new FixedSettingsAccess(), $section)->write(new WizardForm('form'), [
            'secured' => 'changed',
            FormSettingsSections::toggleName('app.secured') => true,
        ]);

        self::assertSame([
            'secured' => 'changed',
        ], $section->payload);
    }

    public function testTheToggleNameIsAPlainPayloadKey(): void
    {
        self::assertSame('_open_form_privacy', FormSettingsSections::toggleName('form.privacy'));
        self::assertSame('_open_app_cost_center', FormSettingsSections::toggleName('app.cost-center'));
    }

    private function summarySections(FixedSettingsAccess $access): FormSettingsSections
    {
        return new FormSettingsSections($access, [
            new WebhooksSection(new InMemoryWebhookAttempts()),
            new MailSenderSection(),
            $this->section(),
            new FormPrivacySection(),
            new FormAfterSendingSection(),
        ]);
    }

    private function sections(FixedSettingsAccess $access, ?RecordingSettingsSection $section = null): FormSettingsSections
    {
        return new FormSettingsSections($access, [$section ?? $this->section()]);
    }

    private function section(): RecordingSettingsSection
    {
        return new RecordingSettingsSection(self::CONTEXT);
    }
}
