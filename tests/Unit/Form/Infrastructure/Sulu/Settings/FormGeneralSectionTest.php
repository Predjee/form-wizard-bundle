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

    #[DataProvider('publicationUpdates')]
    public function testPublicationUpdates(bool $initial, ?bool $sent, bool $expected): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setPublished($initial);

        new FormGeneralSection()->write($wizard, $sent === null ? [] : [
            'published' => $sent,
        ]);

        self::assertSame($expected, $wizard->isPublished());
        self::assertSame($expected, new FormGeneralSection()->read($wizard)['published']);
    }

    /**
     * @return iterable<string, array{bool, ?bool, bool}>
     */
    public static function publicationUpdates(): iterable
    {
        yield 'unpublish' => [true, false, false];
        yield 'publish' => [false, true, true];
        yield 'retain published' => [true, null, true];
        yield 'retain unpublished' => [false, null, false];
    }

    public function testAValueOfTheWrongTypeIsRejected(): void
    {
        $this->expectException(InvalidWizardDefinition::class);

        new FormGeneralSection()->write(new WizardForm('wizard'), [
            'enabled' => 'yes',
        ]);
    }
}
