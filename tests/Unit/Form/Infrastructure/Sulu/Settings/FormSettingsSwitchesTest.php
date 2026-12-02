<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\CompletionMessages;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;

/**
 * The switches of the registering and after-sending sections (ADR 015): derived on read, never stored.
 */
final class FormSettingsSwitchesTest extends TestCase
{
    private const array LINK = [
        'href' => '123',
        'provider' => 'page',
    ];

    public function testANewFormHasEveryOptionalValueOff(): void
    {
        $values = $this->read(new WizardForm('wizard'));

        self::assertFalse($values['limitRegistrations']);
        self::assertFalse($values['closeOnDate']);
        self::assertFalse($values['redirectAfterSending']);
    }

    public function testAnExistingFormOpensWithTheSwitchesOfItsStoredValues(): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setAvailabilitySettings(new AvailabilitySettings(50, new \DateTimeImmutable('2027-01-01 12:00'), 'Full'));
        $wizard->setCompletionMessages(new CompletionMessages(successLink: self::LINK));

        $values = $this->read($wizard);

        self::assertTrue($values['limitRegistrations']);
        self::assertTrue($values['closeOnDate']);
        self::assertTrue($values['redirectAfterSending']);
        self::assertSame('2027-01-01T12:00:00', $values['openUntil']);
    }

    public function testAnEmptyStoredLinkIsShownAsSwitchedOff(): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setCompletionMessages(new CompletionMessages(successLink: [
            'href' => '',
            'provider' => null,
        ]));

        self::assertFalse($this->read($wizard)['redirectAfterSending']);
    }

    /**
     * @param array<string, mixed>|null $expectedLink
     */
    #[DataProvider('valueSwitches')]
    public function testValueSwitchesMapOntoTheStoredValues(?bool $switch, ?int $expectedMax, ?string $expectedOpenUntil, ?array $expectedLink): void
    {
        $wizard = $this->write([
            'successLink' => self::LINK,
            'openUntil' => '2027-01-01T12:00:00',
            'maxRegistrations' => 50,
            'limitRegistrations' => $switch,
            'closeOnDate' => $switch,
            'redirectAfterSending' => $switch,
        ]);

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
        $wizard = $this->write([
            'successLink' => [],
            'maxRegistrations' => 0,
        ]);

        self::assertNull($wizard->getAvailabilitySettings()->getMaxRegistrations());
        self::assertSame([], $wizard->getCompletionMessages()->getSuccessLink());
    }

    public function testMissingValuesKeepWhatIsStored(): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setAvailabilitySettings(new AvailabilitySettings(50, new \DateTimeImmutable('2027-01-01 12:00'), 'Full'));
        $wizard->setCompletionMessages(new CompletionMessages(successTitle: 'Thanks', successLink: self::LINK));

        new FormRegisteringSection()->write($wizard, []);
        new FormAfterSendingSection()->write($wizard, []);

        self::assertSame(50, $wizard->getAvailabilitySettings()->getMaxRegistrations());
        self::assertSame('Full', $wizard->getAvailabilitySettings()->getClosedMessage());
        self::assertSame('Thanks', $wizard->getCompletionMessages()->getSuccessTitle());
        self::assertSame(self::LINK, $wizard->getCompletionMessages()->getSuccessLink());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('switchesWithoutValue')]
    public function testASwitchThatIsOnNeedsAValue(array $payload, string $property): void
    {
        try {
            $this->write($payload);
            self::fail('A switch that is on without a value must be rejected.');
        } catch (InvalidWizardDefinition $exception) {
            self::assertSame($property, $exception->property);
            self::assertSame('yiggle_form_wizard.form.switch_errors.' . $property, $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function switchesWithoutValue(): iterable
    {
        yield 'limit without maximum' => [[
            'limitRegistrations' => true,
        ], 'maxRegistrations'];
        yield 'limit with zero' => [[
            'maxRegistrations' => 0,
            'limitRegistrations' => true,
        ], 'maxRegistrations'];
        yield 'close without date' => [[
            'openUntil' => '',
            'closeOnDate' => true,
        ], 'openUntil'];
        yield 'redirect without link' => [[
            'redirectAfterSending' => true,
        ], 'successLink'];
        yield 'redirect with an empty link' => [[
            'successLink' => [
                'href' => '',
            ],
            'redirectAfterSending' => true,
        ], 'successLink'];
    }

    #[DataProvider('closedMessageSwitches')]
    public function testTheClosedMessageIsClearedOnlyWhenNothingCanCloseTheForm(?bool $limit, ?bool $date, ?string $expected): void
    {
        $wizard = $this->write([
            'openUntil' => '2027-01-01T12:00:00',
            'closedMessage' => 'Full',
            'maxRegistrations' => 50,
            'limitRegistrations' => $limit,
            'closeOnDate' => $date,
        ]);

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

    /**
     * @return array<string, mixed>
     */
    private function read(WizardForm $wizard): array
    {
        return [...new FormRegisteringSection()->read($wizard), ...new FormAfterSendingSection()->read($wizard)];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function write(array $payload): WizardForm
    {
        $wizard = new WizardForm('wizard');
        new FormRegisteringSection()->write($wizard, $payload);
        new FormAfterSendingSection()->write($wizard, $payload);

        return $wizard;
    }
}
