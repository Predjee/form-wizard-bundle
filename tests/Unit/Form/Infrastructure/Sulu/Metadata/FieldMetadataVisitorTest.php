<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Sulu\Metadata;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\ConditionFieldMetadataFactory;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FieldMetadataFactory;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FieldMetadataVisitor;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\EmailFieldTypeHandler;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\QuantityWithPriceFieldTypeHandler;
use Yiggle\Hive\Tests\Fixtures\Extension\RatingFieldTypeHandler;
use Yiggle\Hive\Tests\Support\Pricing\FieldPrices;

final class FieldMetadataVisitorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function editors(): iterable
    {
        yield 'block editor' => [FieldMetadataVisitor::EDITOR_BLOCKS, 'block'];
        yield 'form builder' => [FieldMetadataVisitor::EDITOR_BUILDER, 'fw_steps_builder'];
    }

    #[DataProvider('editors')]
    public function testTheEditorOnlyChangesTheTypeOfTheStepsField(string $editor, string $expectedType): void
    {
        $steps = $this->visit($editor);

        self::assertSame($expectedType, $steps->getType());
        self::assertSame('step', $steps->getDefaultType());
        self::assertSame(1, $steps->getMinOccurs());

        $stepType = $steps->getTypes()['step'];
        self::assertSame(['title', 'stepInstruction', 'conditions', 'id', 'fields'], array_keys($stepType->getItems()));
        $fields = $stepType->getItems()['fields'];
        self::assertInstanceOf(FieldMetadata::class, $fields);
        self::assertSame('block', $fields->getType());
    }

    public function testTheBuilderIsTheDefaultEditor(): void
    {
        $registry = new FieldTypeRegistry(new ServiceLocator([]));
        $translator = $this->createStub(TranslatorInterface::class);
        $conditionFields = new ConditionFieldMetadataFactory(new ConditionFieldTypes($registry), $translator);
        $visitor = new FieldMetadataVisitor(
            $registry,
            new FieldMetadataFactory($registry, $translator, $conditionFields, new NoPaymentProfile()),
            $translator,
            $conditionFields,
        );
        $form = new FormMetadata();
        $form->setKey('hive_form_steps');

        $visitor->visitFormMetadata($form, 'en');

        $steps = $form->getItems()['steps'];
        self::assertInstanceOf(FieldMetadata::class, $steps);
        self::assertSame(FieldMetadataVisitor::BUILDER_FIELD_TYPE, $steps->getType());
    }

    public function testEveryFieldTypeCarriesItsPaletteIconAndCategory(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $steps = $this->visit(FieldMetadataVisitor::EDITOR_BUILDER, [
            EmailFieldTypeHandler::KEY => static fn (): EmailFieldTypeHandler => new EmailFieldTypeHandler($translator),
            RatingFieldTypeHandler::KEY => static fn (): RatingFieldTypeHandler => new RatingFieldTypeHandler(),
            QuantityWithPriceFieldTypeHandler::KEY => static fn (): QuantityWithPriceFieldTypeHandler => new QuantityWithPriceFieldTypeHandler($translator),
        ]);
        $fields = $steps->getTypes()['step']->getItems()['fields'];
        self::assertInstanceOf(FieldMetadata::class, $fields);

        $presentation = static fn (string $key): array => $fields->getTypes()[$key]
            ->findTag(FieldMetadataVisitor::PRESENTATION_TAG)?->getAttributes() ?? [];

        self::assertSame([
            'icon' => 'su-envelope',
            'category' => 'basic',
            'priced' => 'false',
        ], $presentation(EmailFieldTypeHandler::KEY));
        self::assertSame([
            'icon' => FieldMetadataVisitor::DEFAULT_ICON,
            'category' => 'advanced',
            'priced' => 'true',
        ], $presentation(RatingFieldTypeHandler::KEY));
        self::assertSame('true', $presentation(QuantityWithPriceFieldTypeHandler::KEY)['priced'] ?? null);
    }

    public function testOtherFormsAreLeftAlone(): void
    {
        $form = new FormMetadata();
        $form->setKey('hive_form_settings');

        $this->visitor(FieldMetadataVisitor::EDITOR_BUILDER)->visitFormMetadata($form, 'en');

        self::assertSame([], $form->getItems());
    }

    /**
     * @param array<string, callable(): object> $handlers
     */
    private function visit(string $editor, array $handlers = []): FieldMetadata
    {
        $form = new FormMetadata();
        $form->setKey('hive_form_steps');

        $this->visitor($editor, $handlers)->visitFormMetadata($form, 'en');

        $steps = $form->getItems()['steps'];
        self::assertInstanceOf(FieldMetadata::class, $steps);

        return $steps;
    }

    /**
     * @param array<string, callable(): object> $handlers
     */
    private function visitor(string $editor, array $handlers = []): FieldMetadataVisitor
    {
        $registry = new FieldTypeRegistry(new ServiceLocator($handlers));
        $translator = $this->createStub(TranslatorInterface::class);
        $conditionFields = new ConditionFieldMetadataFactory(new ConditionFieldTypes($registry), $translator);

        return new FieldMetadataVisitor(
            $registry,
            new FieldMetadataFactory($registry, $translator, $conditionFields, new NoPaymentProfile()),
            $translator,
            $conditionFields,
            $editor,
            prices: FieldPrices::calculator([
                RatingFieldTypeHandler::KEY => new RatingFieldTypeHandler(),
            ]),
        );
    }
}
