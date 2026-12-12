<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormGeneralSection;

final class FormGeneralSectionTest extends TestCase
{
    #[DataProvider('localeUpdates')]
    public function testLocaleUpdates(?string $initial, ?string $sent, ?string $expected, string $shown): void
    {
        $form = new Form('wizard');
        $form->changeLocale($initial);

        new FormGeneralSection()->write($form, [
            'locale' => $sent,
        ]);

        self::assertSame($expected, $form->getLocale());
        self::assertSame($shown, new FormGeneralSection()->read($form)['locale']);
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
        $this->expectException(InvalidFormDefinition::class);

        new FormGeneralSection()->write(new Form('wizard'), [
            'locale' => '../nl',
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('statusUpdates')]
    public function testStatusUpdates(bool $initial, array $payload, bool $expected): void
    {
        $form = self::withQuestion();
        $initial ? $form->publish() : $form->unpublish();

        new FormGeneralSection()->write($form, $payload);

        self::assertSame($expected, $form->isPublished());
        self::assertSame($expected ? 'online' : 'draft', new FormGeneralSection()->read($form)['status']);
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
        yield 'retain online' => [true, [], true];
        yield 'retain draft' => [false, [], false];
    }

    public function testAnUnknownStatusIsRejected(): void
    {
        try {
            new FormGeneralSection()->write(new Form('wizard'), [
                'status' => 'archived',
            ]);
            self::fail('An unknown status was accepted.');
        } catch (InvalidFormDefinition $exception) {
            self::assertSame('status', $exception->property);
        }
    }

    public function testAValueOfTheWrongTypeIsRejected(): void
    {
        $this->expectException(InvalidFormDefinition::class);

        new FormGeneralSection()->write(new Form('wizard'), [
            'status' => true,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('onlineRequests')]
    public function testAFormWithoutQuestionsCannotGoOnline(bool $initial, array $payload): void
    {
        $form = new Form('wizard');
        $form->addStep(new Step('step'));
        $initial ? $form->publish() : $form->unpublish();

        try {
            new FormGeneralSection()->write($form, $payload);
            self::fail('A form without questions went online.');
        } catch (InvalidFormDefinition $exception) {
            self::assertSame('status', $exception->property);
            self::assertSame('yiggle_hive.form.status_needs_questions', $exception->getMessage());
        }

        self::assertSame($initial, $form->isPublished());
    }

    /**
     * @return iterable<string, array{bool, array<string, mixed>}>
     */
    public static function onlineRequests(): iterable
    {
        yield 'status online' => [false, [
            'status' => 'online',
        ]];
        yield 'an online form without questions is saved as online' => [true, [
            'status' => 'online',
        ]];
    }

    public function testAFormWithoutQuestionsKeepsItsStatusWhenNoneIsSent(): void
    {
        $form = new Form('wizard');

        new FormGeneralSection()->write($form, [
            'locale' => 'nl',
        ]);

        self::assertTrue($form->isPublished());
    }

    public function testAFormWithoutQuestionsCanBeADraft(): void
    {
        $form = new Form('wizard');

        new FormGeneralSection()->write($form, [
            'status' => 'draft',
        ]);

        self::assertFalse($form->isPublished());
    }

    private static function withQuestion(): Form
    {
        $form = new Form('wizard');
        $step = new Step('step');
        $form->addStep($step);
        $field = new Field('field');
        $field->rename('name');
        $field->relabel('Name');
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field, 'step-field'));

        return $form;
    }
}
