<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormSettingsMapper;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\UserInterface\Admin\Resource\WizardFormResource;

final class FormLocaleSettingTest extends TestCase
{
    #[DataProvider('localeUpdates')]
    public function testAdminLocaleUpdates(?string $initial, ?string $input, ?string $expected, string $shown): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setLocale($initial);

        new FormSettingsMapper()->apply($wizard, new WizardFormAggregateInput(title: 'Wizard', locale: $input));

        self::assertSame($expected, $wizard->getLocale());
        self::assertSame($shown, WizardFormResource::fromEntity($wizard)->locale);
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

        new FormSettingsMapper()->apply(new WizardForm('wizard'), new WizardFormAggregateInput(title: 'Wizard', locale: '../nl'));
    }
}
