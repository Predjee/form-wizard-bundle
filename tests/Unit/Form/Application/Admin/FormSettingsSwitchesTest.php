<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormSettingsMapper;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\CompletionMessages;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\UserInterface\Admin\Resource\WizardFormResource;

final class FormSettingsSwitchesTest extends TestCase
{
    private const array LINK = [
        'href' => '123',
        'provider' => 'page',
    ];

    public function testANewFormHasEveryOptionalValueOffAndBothMailsOn(): void
    {
        $resource = WizardFormResource::fromEntity(new WizardForm('wizard'));

        self::assertFalse($resource->limitRegistrations);
        self::assertFalse($resource->closeOnDate);
        self::assertFalse($resource->redirectAfterSending);
        self::assertTrue($resource->sendAdminMails);
        self::assertTrue($resource->sendCustomerMails);
    }

    public function testAnExistingFormOpensWithTheSwitchesOfItsStoredValues(): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setAvailabilitySettings(new AvailabilitySettings(50, new \DateTimeImmutable('2027-01-01 12:00'), 'Full'));
        $wizard->setCompletionMessages(new CompletionMessages(successLink: self::LINK));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true));

        $resource = WizardFormResource::fromEntity($wizard);

        self::assertTrue($resource->limitRegistrations);
        self::assertTrue($resource->closeOnDate);
        self::assertTrue($resource->redirectAfterSending);
        self::assertFalse($resource->sendAdminMails);
        self::assertFalse($resource->sendCustomerMails);
    }

    public function testAnEmptyStoredLinkIsShownAsSwitchedOff(): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setCompletionMessages(new CompletionMessages(successLink: [
            'href' => '',
            'provider' => null,
        ]));

        self::assertFalse(WizardFormResource::fromEntity($wizard)->redirectAfterSending);
    }

    /**
     * @param array<string, mixed>|null $expectedLink
     */
    #[DataProvider('valueSwitches')]
    public function testValueSwitchesMapOntoTheStoredValues(?bool $switch, ?int $expectedMax, ?string $expectedOpenUntil, ?array $expectedLink): void
    {
        $wizard = $this->apply(new WizardFormAggregateInput(
            title: 'Wizard',
            successLink: self::LINK,
            openUntil: '2027-01-01T12:00:00',
            maxRegistrations: 50,
            limitRegistrations: $switch,
            closeOnDate: $switch,
            redirectAfterSending: $switch,
        ));

        self::assertSame($expectedMax, $wizard->getAvailabilitySettings()->getMaxRegistrations());
        self::assertSame($expectedOpenUntil, $wizard->getAvailabilitySettings()->getOpenUntil()?->format('Y-m-d H:i'));
        self::assertSame($expectedLink, $wizard->getCompletionMessages()->getSuccessLink());
    }

    /**
     * @return iterable<string, array{?bool, ?int, ?string, array<string, mixed>|null}>
     */
    public static function valueSwitches(): iterable
    {
        yield 'switches not sent keep the sent values' => [null, 50, '2027-01-01 12:00', self::LINK];
        yield 'switches on keep the sent values' => [true, 50, '2027-01-01 12:00', self::LINK];
        yield 'switches off clear the values' => [false, null, null, null];
    }

    public function testValuesWithoutSwitchesAreStoredAsBefore(): void
    {
        $wizard = $this->apply(new WizardFormAggregateInput(title: 'Wizard', successLink: [], maxRegistrations: 0));

        self::assertNull($wizard->getAvailabilitySettings()->getMaxRegistrations());
        self::assertSame([], $wizard->getCompletionMessages()->getSuccessLink());
    }

    #[DataProvider('switchesWithoutValue')]
    public function testASwitchThatIsOnNeedsAValue(WizardFormAggregateInput $input, string $property): void
    {
        try {
            $this->apply($input);
            self::fail('A switch that is on without a value must be rejected.');
        } catch (InvalidWizardDefinition $exception) {
            self::assertSame($property, $exception->property);
            self::assertSame('yiggle_form_wizard.form.switch_errors.' . $property, $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{WizardFormAggregateInput, string}>
     */
    public static function switchesWithoutValue(): iterable
    {
        yield 'limit without maximum' => [new WizardFormAggregateInput(title: 'Wizard', limitRegistrations: true), 'maxRegistrations'];
        yield 'limit with zero' => [new WizardFormAggregateInput(title: 'Wizard', maxRegistrations: 0, limitRegistrations: true), 'maxRegistrations'];
        yield 'close without date' => [new WizardFormAggregateInput(title: 'Wizard', openUntil: '', closeOnDate: true), 'openUntil'];
        yield 'redirect without link' => [new WizardFormAggregateInput(title: 'Wizard', redirectAfterSending: true), 'successLink'];
        yield 'redirect with an empty link' => [new WizardFormAggregateInput(title: 'Wizard', successLink: [
            'href' => '',
        ], redirectAfterSending: true), 'successLink'];
    }

    #[DataProvider('closedMessageSwitches')]
    public function testTheClosedMessageIsClearedOnlyWhenNothingCanCloseTheForm(?bool $limit, ?bool $date, ?string $expected): void
    {
        $wizard = $this->apply(new WizardFormAggregateInput(
            title: 'Wizard',
            openUntil: '2027-01-01T12:00:00',
            closedMessage: 'Full',
            maxRegistrations: 50,
            limitRegistrations: $limit,
            closeOnDate: $date,
        ));

        self::assertSame($expected, $wizard->getAvailabilitySettings()->getClosedMessage());
    }

    /**
     * @return iterable<string, array{?bool, ?bool, ?string}>
     */
    public static function closedMessageSwitches(): iterable
    {
        yield 'no switches sent' => [null, null, 'Full'];
        yield 'both on' => [true, true, 'Full'];
        yield 'only the limit' => [true, false, 'Full'];
        yield 'only the date' => [false, true, 'Full'];
        yield 'both off' => [false, false, null];
    }

    #[DataProvider('mailSwitches')]
    public function testMailSwitchesAreTheInverseOfTheStoredDisableFlags(bool $stored, ?bool $disable, ?bool $send, bool $expectedDisabled): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails($stored)->withDisableCustomerMails($stored));

        new FormSettingsMapper()->apply($wizard, new WizardFormAggregateInput(
            title: 'Wizard',
            disableAdminMails: $disable,
            disableCustomerMails: $disable,
            sendAdminMails: $send,
            sendCustomerMails: $send,
        ));

        self::assertSame($expectedDisabled, $wizard->getMailSettings()->isDisableAdminMails());
        self::assertSame($expectedDisabled, $wizard->getMailSettings()->isDisableCustomerMails());
        self::assertSame(! $expectedDisabled, WizardFormResource::fromEntity($wizard)->sendAdminMails);
        self::assertSame(! $expectedDisabled, WizardFormResource::fromEntity($wizard)->sendCustomerMails);
    }

    /**
     * @return iterable<string, array{bool, ?bool, ?bool, bool}>
     */
    public static function mailSwitches(): iterable
    {
        yield 'nothing sent keeps sending' => [false, null, null, false];
        yield 'nothing sent keeps disabled' => [true, null, null, true];
        yield 'old disable key still works' => [false, true, null, true];
        yield 'switch on enables' => [true, null, true, false];
        yield 'switch off disables' => [false, null, false, true];
        yield 'switch wins over a stale disable key' => [true, true, true, false];
        yield 'switch off wins over a stale enable key' => [false, false, false, true];
    }

    private function apply(WizardFormAggregateInput $input): WizardForm
    {
        $wizard = new WizardForm('wizard');
        new FormSettingsMapper()->apply($wizard, $input);

        return $wizard;
    }
}
