<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Form;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\ConditionFieldMetadataFactory;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FieldMetadataFactory;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FieldMetadataVisitor;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;
use Yiggle\Hive\Tests\Integration\IntegrationTestCase;
use Yiggle\Hive\Tests\Support\Translation\StrictTranslator;

/**
 * The builder's settings of every field type the bundle registers, with their condition fields, are translated in
 * English and Dutch.
 */
final class FieldTypeMetadataTranslationsTest extends IntegrationTestCase
{
    public function testEverySettingOfEveryFieldTypeIsTranslated(): void
    {
        $registry = self::service(FieldTypeRegistryInterface::class);
        $translator = StrictTranslator::ofBundle();
        $conditionFields = new ConditionFieldMetadataFactory(new ConditionFieldTypes($registry), $translator);
        $visitor = new FieldMetadataVisitor(
            $registry,
            new FieldMetadataFactory(
                $registry,
                $translator,
                $conditionFields,
                self::service(FormPaymentProfileInterface::class),
                // Every category has a rate, so the second reduced rate is offered too.
                new class() implements TaxRatePercentagesInterface {
                    public function current(): array
                    {
                        return array_fill_keys(array_map(static fn (TaxCategory $category): string => $category->value, TaxCategory::cases()), '10');
                    }
                },
                self::service(PriceCalculatorInterface::class),
                self::service(OptionSourceRegistry::class),
            ),
            $translator,
            $conditionFields,
            prices: self::service(PriceCalculatorInterface::class),
            payments: self::service(FormPaymentProfileInterface::class),
        );

        foreach (StrictTranslator::LOCALES as $locale) {
            $form = new FormMetadata();
            $form->setKey('hive_form_steps');
            $visitor->visitFormMetadata($form, $locale);
            self::assertArrayHasKey('steps', $form->getItems());
        }
    }

    #[\Override]
    protected function assertPostConditions(): void
    {
        $missing = array_values(array_filter(StrictTranslator::missing(), static fn (string $entry): bool => ! str_contains($entry, '.acme_')));
        sort($missing);
        self::assertSame([], $missing, 'Translations missing; add them to translations/*.en.yaml and *.nl.yaml.');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
