<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\CompletionMessages;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;

/**
 * The switches of the registering and after-sending sections: derived on read, never stored.
 */
final class FormSettingsSwitchesTest extends TestCase
{
    private const array LINK = [
        'href' => '123',
        'provider' => 'page',
    ];

    public function testANewFormHasEveryOptionalValueOff(): void
    {
        $values = $this->read(new Form('wizard'));

        self::assertFalse($values['limitRegistrations']);
        self::assertFalse($values['closeOnDate']);
        self::assertFalse($values['redirectAfterSending']);
    }

    public function testAnExistingFormOpensWithTheSwitchesOfItsStoredValues(): void
    {
        $form = new Form('wizard');
        $form->changeAvailability(new AvailabilitySettings(50, new \DateTimeImmutable('2027-01-01 12:00'), 'Full'));
        $form->changeCompletionMessages(new CompletionMessages(successLink: self::LINK));

        $values = $this->read($form);

        self::assertTrue($values['limitRegistrations']);
        self::assertTrue($values['closeOnDate']);
        self::assertTrue($values['redirectAfterSending']);
        self::assertSame('2027-01-01T12:00:00', $values['openUntil']);
    }

    public function testAnEmptyStoredLinkIsShownAsSwitchedOff(): void
    {
        $form = new Form('wizard');
        $form->changeCompletionMessages(new CompletionMessages(successLink: [
            'href' => '',
            'provider' => null,
        ]));

        self::assertFalse($this->read($form)['redirectAfterSending']);
    }

    /**
     * @param array<string, mixed>|null $expectedLink
     */
    #[DataProvider('valueSwitches')]
    public function testValueSwitchesMapOntoTheStoredValues(?bool $switch, ?int $expectedMax, ?string $expectedOpenUntil, ?array $expectedLink): void
    {
        $form = $this->write([
            'successLink' => self::LINK,
            'openUntil' => '2027-01-01T12:00:00',
            'maxRegistrations' => 50,
            'limitRegistrations' => $switch,
            'closeOnDate' => $switch,
            'redirectAfterSending' => $switch,
        ]);

        self::assertSame($expectedMax, $form->getAvailabilitySettings()->getMaxRegistrations());
        self::assertSame($expectedOpenUntil, $form->getAvailabilitySettings()->getOpenUntil()?->format('Y-m-d H:i'));
        self::assertSame($expectedLink, $form->getCompletionMessages()->getSuccessLink());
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
        $form = $this->write([
            'successLink' => [],
            'maxRegistrations' => 0,
        ]);

        self::assertNull($form->getAvailabilitySettings()->getMaxRegistrations());
        self::assertSame([], $form->getCompletionMessages()->getSuccessLink());
    }

    public function testMissingValuesKeepWhatIsStored(): void
    {
        $form = new Form('wizard');
        $form->changeAvailability(new AvailabilitySettings(50, new \DateTimeImmutable('2027-01-01 12:00'), 'Full'));
        $form->changeCompletionMessages(new CompletionMessages(successTitle: 'Thanks', successLink: self::LINK));

        new FormRegisteringSection()->write($form, []);
        new FormAfterSendingSection()->write($form, []);

        self::assertSame(50, $form->getAvailabilitySettings()->getMaxRegistrations());
        self::assertSame('Full', $form->getAvailabilitySettings()->getClosedMessage());
        self::assertSame('Thanks', $form->getCompletionMessages()->getSuccessTitle());
        self::assertSame(self::LINK, $form->getCompletionMessages()->getSuccessLink());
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
        } catch (InvalidFormDefinition $exception) {
            self::assertSame($property, $exception->property);
            self::assertSame('yiggle_hive.form.switch_errors.' . $property, $exception->getMessage());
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
        $form = $this->write([
            'openUntil' => '2027-01-01T12:00:00',
            'closedMessage' => 'Full',
            'maxRegistrations' => 50,
            'limitRegistrations' => $limit,
            'closeOnDate' => $date,
        ]);

        self::assertSame($expected, $form->getAvailabilitySettings()->getClosedMessage());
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
    private function read(Form $form): array
    {
        return [...new FormRegisteringSection()->read($form), ...new FormAfterSendingSection()->read($form)];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function write(array $payload): Form
    {
        $form = new Form('wizard');
        new FormRegisteringSection()->write($form, $payload);
        new FormAfterSendingSection()->write($form, $payload);

        return $form;
    }
}
