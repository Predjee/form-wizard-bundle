<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormGeneralSection;

final class FormGeneralSectionTest extends TestCase
{
    #[DataProvider('localeUpdates')]
    public function testLocaleUpdates(?string $initial, ?string $sent, ?string $expected, string $shown): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setLocale($initial);

        new FormGeneralSection()->write($wizard, [
            'locale' => $sent,
        ]);

        self::assertSame($expected, $wizard->getLocale());
        self::assertSame($shown, new FormGeneralSection()->read($wizard)['locale']);
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string, string}>
     */
    public static function localeUpdates(): iterable
    {
        yield 'new form follows the default' => [null, null, null, 'default'];
        yield 'set a locale' => [null, 'nl', 'nl', 'nl'];
        yield 'set a regional locale' => [null, 'en_us', 'en_us', 'en_us'];
        yield 'keep when not sent' => ['de', null, 'de', 'de'];
        yield 'back to the default' => ['de', 'default', null, 'default'];
        yield 'empty means the default' => ['de', '', null, 'default'];
    }

    public function testRejectsSomethingThatIsNotALocale(): void
    {
        $this->expectException(InvalidWizardDefinition::class);

        new FormGeneralSection()->write(new WizardForm('wizard'), [
            'locale' => '../nl',
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('statusUpdates')]
    public function testStatusUpdates(bool $initial, array $payload, bool $expected): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setPublished($initial);

        new FormGeneralSection()->write($wizard, $payload);

        self::assertSame($expected, $wizard->isPublished());
        self::assertSame($expected ? 'online' : 'draft', new FormGeneralSection()->read($wizard)['status']);
    }

    /**
     * @return iterable<string, array{bool, array<string, mixed>, bool}>
     */
    public static function statusUpdates(): iterable
    {
        yield 'to draft' => [true, [
            'status' => 'draft',
        ], false];
        yield 'online' => [false, [
            'status' => 'online',
        ], true];
        yield 'status wins over a stale published' => [true, [
            'status' => 'draft',
            'published' => true,
        ], false];
        yield 'old key unpublishes' => [true, [
            'published' => false,
        ], false];
        yield 'old key publishes' => [false, [
            'published' => true,
        ], true];
        yield 'retain online' => [true, [], true];
        yield 'retain draft' => [false, [], false];
    }

    public function testTheOldEnabledKeyIsStillStored(): void
    {
        $wizard = new WizardForm('wizard');

        new FormGeneralSection()->write($wizard, [
            'enabled' => false,
        ]);

        self::assertFalse($wizard->isEnabled());
        self::assertArrayNotHasKey('enabled', new FormGeneralSection()->read($wizard));
    }

    public function testAnUnknownStatusIsRejected(): void
    {
        try {
            new FormGeneralSection()->write(new WizardForm('wizard'), [
                'status' => 'archived',
            ]);
            self::fail('An unknown status was accepted.');
        } catch (InvalidWizardDefinition $exception) {
            self::assertSame('status', $exception->property);
        }
    }

    public function testAValueOfTheWrongTypeIsRejected(): void
    {
        $this->expectException(InvalidWizardDefinition::class);

        new FormGeneralSection()->write(new WizardForm('wizard'), [
            'enabled' => 'yes',
        ]);
    }
}
