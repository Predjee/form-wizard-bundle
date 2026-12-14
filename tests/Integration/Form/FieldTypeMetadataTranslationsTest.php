<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Form;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Yiggle\Hive\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldRole;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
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
        $visitor = self::visitor(self::service(FormPaymentProfileInterface::class));

        foreach (StrictTranslator::LOCALES as $locale) {
            $form = new FormMetadata();
            $form->setKey('hive_form_steps');
            $visitor->visitFormMetadata($form, $locale);
            self::assertArrayHasKey('steps', $form->getItems());
        }
    }

    public function testASellerOutsideTaxIsNotAskedAboutTax(): void
    {
        $payments = self::service(FormPaymentProfileInterface::class);
        $outsideTax = new readonly class($payments) implements FormPaymentProfileInterface {
            public function __construct(
                private FormPaymentProfileInterface $inner,
            ) {
            }

            public function offersPrices(): bool
            {
                return $this->inner->offersPrices();
            }

            public function offersPayments(): bool
            {
                return $this->inner->offersPayments();
            }

            public function costsMoney(FormInterface $form): bool
            {
                return $this->inner->costsMoney($form);
            }

            public function collectsPayment(FormInterface $form): bool
            {
                return $this->inner->collectsPayment($form);
            }

            public function currency(FormInterface $form): string
            {
                return $this->inner->currency($form);
            }

            public function showsReceipt(FormInterface $form): bool
            {
                return $this->inner->showsReceipt($form);
            }

            public function chargesTax(): bool
            {
                return false;
            }

            public function sellsToBusinesses(FormInterface $form): bool
            {
                return $this->inner->sellsToBusinesses($form);
            }
        };

        $charging = self::settingsOf(self::visitor($payments), CoreFieldType::CHOICE_WITH_PRICE, CoreFieldType::TEXT);
        $outside = self::settingsOf(self::visitor($outsideTax), CoreFieldType::CHOICE_WITH_PRICE, CoreFieldType::TEXT);

        self::assertContains(TaxCategory::CONFIG_KEY, $charging['keys']);
        self::assertNotContains(TaxCategory::CONFIG_KEY, $outside['keys']);
        self::assertNotContains(TaxCategory::PRICES_EXCLUDE_TAX_KEY, $outside['keys']);
        self::assertContains(FieldRole::TaxId->value, $charging['roles']);
        self::assertSame([], array_values(array_intersect($outside['roles'], [FieldRole::TaxId->value, FieldRole::BillingRegion->value])));
        self::assertContains(FieldRole::CompanyName->value, $outside['roles']);
        self::assertContains(FieldRole::BillingPostalCode->value, $outside['roles']);
    }

    #[\Override]
    protected function assertPostConditions(): void
    {
        $missing = array_values(array_filter(StrictTranslator::missing(), static fn (string $entry): bool => ! str_contains($entry, '.acme_')));
        sort($missing);
        self::assertSame([], $missing, 'Translations missing; add them to translations/*.en.yaml and *.nl.yaml.');
    }

    private static function visitor(FormPaymentProfileInterface $payments): FieldMetadataVisitor
    {
        $registry = self::service(FieldTypeRegistryInterface::class);
        $translator = StrictTranslator::ofBundle();
        $conditionFields = new ConditionFieldMetadataFactory(new ConditionFieldTypes($registry), $translator);
        return new FieldMetadataVisitor(
            $registry,
            new FieldMetadataFactory(
                $registry,
                $translator,
                $conditionFields,
                $payments,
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
            payments: $payments,
        );

    }

    /**
     * @return array{keys: list<string>, roles: list<string>} the settings of the priced type, the roles of the text type
     */
    private static function settingsOf(FieldMetadataVisitor $visitor, string $priced, string $text): array
    {
        $form = new FormMetadata();
        $form->setKey('hive_form_steps');
        $visitor->visitFormMetadata($form, 'en');
        $steps = $form->getItems()['steps'];
        self::assertInstanceOf(FieldMetadata::class, $steps);
        $fields = $steps->getTypes()['step']->getItems()['fields'];
        self::assertInstanceOf(FieldMetadata::class, $fields);
        $types = $fields->getTypes();
        $role = $types[$text]->getItems()['role'] ?? null;
        $roles = [];
        $values = $role instanceof FieldMetadata ? ($role->getOptions()['values'] ?? null) : null;
        foreach ($values instanceof OptionMetadata && \is_array($values->getValue()) ? $values->getValue() : [] as $option) {
            $roles[] = (string) $option->getName();
        }

        return [
            'keys' => array_map(strval(...), array_keys($types[$priced]->getItems())),
            'roles' => $roles,
        ];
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
