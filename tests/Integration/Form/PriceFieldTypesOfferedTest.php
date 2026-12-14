<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Form;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\ConditionFieldMetadataFactory;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FieldMetadataFactory;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FieldMetadataVisitor;
use Yiggle\Hive\Tests\Integration\IntegrationTestCase;
use Yiggle\Hive\Tests\Support\Translation\StrictTranslator;

/**
 * The builder palette offers the price field types exactly when the installation offers prices, whatever the form
 * costs: adding a price field is how a free form starts costing money.
 */
final class PriceFieldTypesOfferedTest extends IntegrationTestCase
{
    private const array PRICE_TYPES = [
        CoreFieldType::CHECKBOX_WITH_PRICE,
        CoreFieldType::CHOICE_WITH_PRICE,
        CoreFieldType::QUANTITY_WITH_PRICE,
        CoreFieldType::RADIO_WITH_PRICE,
    ];

    public function testAFreeFormOnAnInstallationWithMoneyOffersEveryPriceFieldType(): void
    {
        $payments = self::service(FormPaymentProfileInterface::class);
        $form = new Form('free');
        self::assertTrue($payments->offersPrices());
        self::assertFalse($payments->costsMoney($form));

        $offered = self::offeredByType($payments, $form);

        foreach (self::PRICE_TYPES as $type) {
            self::assertSame('true', $offered[$type] ?? null, $type);
        }
        self::assertSame('true', $offered[CoreFieldType::TEXT]);
    }

    public function testAnInstallationWithoutMoneyKeepsThePriceFieldTypesOutOfThePalette(): void
    {
        $offered = self::offeredByType(new NoPaymentProfile(), new Form('free'));

        foreach (self::PRICE_TYPES as $type) {
            self::assertSame('false', $offered[$type] ?? null, $type);
        }
        self::assertSame('true', $offered[CoreFieldType::TEXT]);
    }

    #[\Override]
    protected function assertPostConditions(): void
    {
        self::assertSame([], array_values(array_filter(StrictTranslator::missing(), static fn (string $entry): bool => ! str_contains($entry, '.acme_'))));
    }

    /**
     * @return array<string, string> the `offered` attribute of the palette tag per field type
     */
    private static function offeredByType(FormPaymentProfileInterface $payments, Form $form): array
    {
        $registry = self::service(FieldTypeRegistryInterface::class);
        $translator = StrictTranslator::ofBundle();
        $forms = self::createStub(FormRepositoryInterface::class);
        $forms->method('findByUuid')->willReturn($form);
        $conditionFields = new ConditionFieldMetadataFactory(new ConditionFieldTypes($registry), $translator);
        $visitor = new FieldMetadataVisitor(
            $registry,
            new FieldMetadataFactory($registry, $translator, $conditionFields, $payments),
            $translator,
            $conditionFields,
            forms: $forms,
            payments: $payments,
        );

        $metadata = new FormMetadata();
        $metadata->setKey('hive_form_steps');
        $visitor->visitFormMetadata($metadata, 'en', [
            'id' => 'free',
        ]);
        $steps = $metadata->getItems()['steps'];
        self::assertInstanceOf(FieldMetadata::class, $steps);
        $fields = $steps->getTypes()['step']->getItems()['fields'];
        self::assertInstanceOf(FieldMetadata::class, $fields);

        $offered = [];
        foreach ($fields->getTypes() as $key => $type) {
            foreach ($type->getTags() as $tag) {
                if ($tag->getName() === FieldMetadataVisitor::PRESENTATION_TAG) {
                    $offered[$key] = (string) $tag->getAttribute('offered');
                }
            }
        }

        return $offered;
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
