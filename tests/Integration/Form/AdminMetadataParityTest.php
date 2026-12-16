<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SchemaMetadataProvider;
use Sulu\Bundle\AdminBundle\Metadata\SchemaMetadata\PropertyMetadataMapperRegistry;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptor;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata\DiscountAmountFields;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata\DiscountCodeForm;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\Hive\Form\Application\Pricing\NoPaymentProfile;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\AdminFormMetadataLoader;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\AdminListMetadataFactory;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\AdminLists;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormAddForm;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormSchema;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormsList;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormStepsForm;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;
use Yiggle\Hive\Processing\Infrastructure\Sulu\Metadata\FailedMessagesList;
use Yiggle\Hive\Processing\Infrastructure\Sulu\Metadata\UnconfirmedSubmissionsList;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Metadata\SubmissionsList;
use Yiggle\Hive\Tests\Support\Form\FormMetadataSnapshot;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;
/**
 * The admin lists and forms built in PHP match the metadata Sulu built from the former XML files
 * (config/lists, config/forms), captured in the fixture before they were removed.
 */ use Yiggle\Hive\Tests\Support\Translation\StrictTranslator;

final class AdminMetadataParityTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../Fixtures/AdminMetadata/xml-baseline.json';

    /**
     * @return iterable<string, array{string}>
     */
    public static function listKeys(): iterable
    {
        foreach (['hive_forms_list', 'hive_submissions_list', 'hive_unconfirmed_submissions_list', 'hive_failed_messages_list'] as $key) {
            yield $key => [$key];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formKeys(): iterable
    {
        foreach (['hive_form_add', 'hive_form_steps', 'hive_discount_code_details'] as $key) {
            yield $key => [$key];
        }
    }

    public function testEveryLabelOfTheListsAndFormsIsTranslated(): void
    {
        StrictTranslator::forget();
        foreach (StrictTranslator::LOCALES as $locale) {
            foreach (self::listKeys() as [$key]) {
                $this->lists(true, StrictTranslator::ofBundle())->getMetadata($key, $locale);
            }
            foreach (self::formKeys() as [$key]) {
                $this->formLoader(StrictTranslator::ofBundle())->getMetadata($key, $locale);
            }
        }

        self::assertSame([], StrictTranslator::missing());
    }

    #[DataProvider('listKeys')]
    public function testListMatchesTheFormerXml(string $key): void
    {
        $expected = self::baseline()['lists'][$key];
        $lists = $this->lists(commerce: true);

        $metadata = $lists->getMetadata($key, 'en');
        self::assertNotNull($metadata);
        $fields = [];
        foreach ($metadata->getFields() as $field) {
            $fields[] = [
                'name' => $field->getName(),
                'label' => $field->getLabel(),
                'type' => $field->getType(),
                'visibility' => $field->getVisibility(),
                'sortable' => $field->isSortable(),
                'transformerTypeParameters' => $field->getTransformerTypeParameters(),
                'filterType' => $field->getFilterType(),
                'filterTypeParameters' => $field->getFilterTypeParameters(),
                'width' => $field->getWidth(),
            ];
        }
        self::assertSame($expected['fields'], $fields);

        $descriptors = [];
        foreach ($lists->getFieldDescriptors($key) ?? [] as $name => $descriptor) {
            $doctrine = $descriptor instanceof DoctrineFieldDescriptor ? $descriptor : null;
            $descriptors[$name] = [
                'class' => $descriptor::class,
                'translation' => $descriptor->getTranslation(),
                'searchability' => $descriptor->getSearchability(),
                'fieldName' => $doctrine?->getFieldName(),
                'entityName' => $doctrine?->getEntityName(),
                'joins' => $doctrine === null ? null : array_keys($doctrine->getJoins()),
            ];
        }
        self::assertSame($expected['descriptors'], $descriptors);
    }

    #[DataProvider('formKeys')]
    public function testFormMatchesTheFormerXml(string $key): void
    {
        $expected = self::baseline()['forms'][$key];

        $metadata = $this->formLoader()->getMetadata($key, 'en');
        self::assertNotNull($metadata);
        self::assertEquals($expected['items'], FormMetadataSnapshot::of($metadata));
        self::assertSame($expected['schema'], json_decode(json_encode($metadata->getSchema(), \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR));
    }

    public function testSubmissionsListLeavesOutPaymentWithoutCommerce(): void
    {
        $metadata = $this->lists(commerce: false)->getMetadata('hive_submissions_list', 'en');
        self::assertNotNull($metadata);

        $fields = $metadata->getFields();
        self::assertArrayNotHasKey('total', $fields);
        self::assertArrayNotHasKey('paymentStatus', $fields);
        self::assertSame(['submitted', 'completed', 'cancelled'], array_keys($fields['status']->getFilterTypeParameters()['options'] ?? []));
    }

    public function testUnknownKeysAreLeftToOtherLoaders(): void
    {
        self::assertNull($this->lists(commerce: true)->getMetadata('pages', 'en'));
        self::assertNull($this->lists(commerce: true)->getFieldDescriptors('pages'));
        self::assertNull($this->formLoader()->getMetadata('page', 'en'));
    }

    private function lists(bool $commerce, TranslatorInterface $translator = new IdentityTranslator()): AdminLists
    {
        $lists = [
            new FormsList(),
            new SubmissionsList($commerce ? PaymentProfiles::of(new InMemoryFormPaymentSettings()) : new NoPaymentProfile()),
            new UnconfirmedSubmissionsList(),
            new FailedMessagesList(),
        ];

        return new AdminLists(
            new ServiceLocator(array_combine(
                array_map(static fn (AdminListInterface $list): string => $list::key(), $lists),
                array_map(static fn (AdminListInterface $list): \Closure => static fn (): AdminListInterface => $list, $lists),
            )),
            new AdminListMetadataFactory($translator),
        );
    }

    private function formLoader(TranslatorInterface $translator = new IdentityTranslator()): AdminFormMetadataLoader
    {
        $forms = [new FormAddForm(), new FormStepsForm(), new DiscountCodeForm(new DiscountAmountFields(new InMemoryFormPaymentSettings()))];

        return new AdminFormMetadataLoader(
            new ServiceLocator(array_combine(
                array_map(static fn (AdminFormInterface $form): string => $form::key(), $forms),
                array_map(static fn (AdminFormInterface $form): \Closure => static fn (): AdminFormInterface => $form, $forms),
            )),
            new SettingsMetadataFactory($translator),
            new FormSchema(new SchemaMetadataProvider(new PropertyMetadataMapperRegistry(new ServiceLocator([])))),
        );
    }

    /**
     * @return array{
     *     lists: array<string, array{fields: list<array<string, mixed>>, descriptors: array<string, array<string, mixed>>}>,
     *     forms: array<string, array{items: list<array<string, mixed>>, schema: array<mixed>}>,
     * }
     */
    private static function baseline(): array
    {
        return json_decode((string) file_get_contents(self::FIXTURE), true, 512, \JSON_THROW_ON_ERROR);
    }
}
