<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\Admin\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsBlockType;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsChoiceCard;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsField;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsFieldOption;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;

final class SettingsSectionBuilderTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(SettingsSectionBuilder): SettingsField, string, array<string, string|int|bool>}>
     */
    public static function kinds(): iterable
    {
        yield 'text' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->text('a', 'l'),
            'text_line',
            [],
        ];
        yield 'text area' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->textArea('a', 'l'),
            'text_area',
            [],
        ];
        yield 'rich text' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->richText('a', 'l'),
            'text_editor',
            [],
        ];
        yield 'number' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->number('a', 'l'),
            'number',
            [],
        ];
        yield 'email' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->email('a', 'l'),
            'email',
            [],
        ];
        yield 'url' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->url('a', 'l'),
            'url',
            [],
        ];
        yield 'link' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->link('a', 'l'),
            'link',
            [],
        ];
        yield 'date and time' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->dateTime('a', 'l'),
            'datetime',
            [],
        ];
        yield 'color' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->color('a', 'l'),
            'color',
            [],
        ];
        yield 'image' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->image('a', 'l'),
            'single_media_selection',
            [
                'types' => 'image',
            ],
        ];
        yield 'switch' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->switch('a', 'l'),
            'checkbox',
            [
                'type' => 'toggler',
            ],
        ];
        yield 'checkbox' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->checkbox('a', 'l'),
            'checkbox',
            [],
        ];
        yield 'single select' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->singleSelect('a', 'l'),
            'single_select',
            [],
        ];
        yield 'select' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->select('a', 'l'),
            'select',
            [],
        ];
        yield 'blocks' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->blocks('a', 'l'),
            'block',
            [],
        ];
        yield 'custom' => [
            static fn (SettingsSectionBuilder $s): SettingsField => $s->field('a', 'hive_mail_text', 'l'),
            'hive_mail_text',
            [],
        ];
    }

    /**
     * @param \Closure(SettingsSectionBuilder): SettingsField $add
     * @param array<string, string|int|bool> $params
     */
    #[DataProvider('kinds')]
    public function testEveryKindMapsToItsSuluFieldType(\Closure $add, string $type, array $params): void
    {
        $section = new SettingsSectionBuilder('section');
        $field = $add($section);

        self::assertSame([$field], $section->fields());
        self::assertSame($type, $field->type());
        self::assertSame('l', $field->label());
        self::assertSame(12, $field->width());
        self::assertFalse($field->isRequired());
        self::assertSame($params, array_column(array_map(static fn (SettingsFieldOption $o): array => [
            'name' => $o->name,
            'value' => $o->value,
        ], $field->options()), 'value', 'name'));
    }

    public function testSectionKeepsTitleHelpAndFieldOrder(): void
    {
        $section = new SettingsSectionBuilder('privacy');
        $section->title('t')->help('h');
        $section->checkbox('b', 'l');
        $section->text('a', 'l');

        self::assertSame('privacy', $section->name());
        self::assertSame('t', $section->titleKey());
        self::assertSame('h', $section->helpKey());
        self::assertSame(['b', 'a'], array_map(static fn (SettingsField $f): string => $f->name(), $section->fields()));
    }

    public function testVisibilityAndAccess(): void
    {
        $section = new SettingsSectionBuilder('s');

        self::assertSame('a == true', $section->text('one', 'l')->visibleWhen('a')->visibleCondition());
        self::assertSame('a == true || b == true', $section->text('two', 'l')->visibleWhen('a', 'b')->visibleCondition());
        self::assertSame('mode != "none"', $section->text('three', 'l')->visibleIf('mode != "none"')->visibleCondition());
        self::assertSame('false', $section->field('id', 'text_line')->hidden()->visibleCondition());
        self::assertSame('true', $section->text('secret', 'l')->readOnly()->disabledCondition());
    }

    public function testChoicesFromAListAndFromAService(): void
    {
        $section = new SettingsSectionBuilder('s');
        $listed = $section->singleSelect('mode', 'l')->defaultValue('none')->choices([
            'none' => 'k.none',
            12 => 'k.twelve',
        ]);
        $served = $section->singleSelect('locale', 'l')->choicesFrom('App\\Admin\\Locales');

        [$default, $values] = $listed->options();
        self::assertSame(['default_value', SettingsFieldOption::STRING, 'none'], [$default->name, $default->type, $default->value]);
        self::assertSame(SettingsFieldOption::COLLECTION, $values->type);
        self::assertSame([
            [
                'name' => 'none',
                'value' => null,
                'title' => 'k.none',
            ],
            [
                'name' => 12,
                'value' => null,
                'title' => 'k.twelve',
            ],
        ], $values->entries);

        [$expression] = $served->options();
        self::assertSame(SettingsFieldOption::EXPRESSION, $expression->type);
        self::assertSame("service('App\\\\Admin\\\\Locales').getValues()", $expression->value);
    }

    public function testCardsCarryTheirExplanationAndIconBesideTheChoices(): void
    {
        $field = (new SettingsSectionBuilder('s'))->singleSelect('mode', 'l')->cards([
            'offline' => new SettingsChoiceCard('k.offline', 'k.offline_info', 'banknote'),
            'online' => new SettingsChoiceCard('k.online'),
        ]);

        $options = [];
        foreach ($field->options() as $option) {
            $options[$option->name] = $option;
        }

        self::assertSame('cards', $options['display']->value);
        self::assertSame(['k.offline', 'k.online'], array_column($options['values']->entries, 'title'));
        self::assertSame([
            [
                'name' => 'offline',
                'value' => 'banknote',
                'title' => 'k.offline_info',
            ],
            [
                'name' => 'online',
                'value' => null,
                'title' => null,
            ],
        ], $options['cards']->entries);
    }

    public function testACardIconIsAName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SettingsChoiceCard('k.label', null, '<svg>');
    }

    public function testBlocksTakeTheirFirstTypeAsDefault(): void
    {
        $section = new SettingsSectionBuilder('s');
        $blocks = $section->blocks('receivers', 'l')
            ->blockType('receiver', 'k.receiver', static function (SettingsBlockType $type): void {
                $type->email('email', 'l')->required();
            })
            ->blockType('group', null, static function (SettingsBlockType $type): void {
            });

        self::assertSame('receiver', $blocks->defaultType());
        [$receiver, $group] = $blocks->blockTypes();
        self::assertSame(['receiver', 'k.receiver'], [$receiver->name(), $receiver->title()]);
        self::assertTrue($receiver->fields()[0]->isRequired());
        self::assertSame(['group', null], [$group->name(), $group->title()]);
    }

    public function testAFieldNameIsUsedOnce(): void
    {
        $section = new SettingsSectionBuilder('s');
        $section->text('a', 'l');

        $this->expectException(\LogicException::class);
        $section->checkbox('a', 'l');
    }

    public function testColspanStaysWithinTheGrid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SettingsSectionBuilder('s')->text('a', 'l')->colspan(13);
    }

    public function testSectionTakesTheFullWidthUnlessNarrowed(): void
    {
        self::assertSame(12, new SettingsSectionBuilder('s')->width());
        self::assertSame(6, new SettingsSectionBuilder('s')->colspan(6)->width());
    }

    public function testSectionColspanStaysWithinTheGrid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SettingsSectionBuilder('s')->colspan(0);
    }
}
