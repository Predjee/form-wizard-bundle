<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Symfony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\SuluAdminBundle;
use Symfony\Component\DependencyInjection\Compiler\RegisterAutoconfigureAttributesPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveClassPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata\DiscountCodeForm;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata\DiscountCodeSeriesAddForm;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata\DiscountCodeSeriesForm;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata\DiscountSeriesCodeForm;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata\DiscountSeriesCodesList;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Metadata\DiscountsList;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\Hive\Form\Application\Admin\FormListColumnInterface;
use Yiggle\Hive\Form\Application\Admin\FormStatusListColumn;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\AdminFormMetadataLoader;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\AdminLists;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormAddForm;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormsList;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormStepsForm;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormAdvancedSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormGeneralSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SettingsFormMetadataLoader;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\AdminMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\CancellationMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\CustomerMailSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailBrandingSection;
use Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Settings\MailSenderSection;
use Yiggle\Hive\Notification\Infrastructure\Webhook\Sulu\Settings\WebhooksSection;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Metadata\ShopSettingsForm;
use Yiggle\Hive\Ordering\Infrastructure\Sulu\Settings\InvoiceSection;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentSection;
use Yiggle\Hive\Payment\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\Hive\Processing\Infrastructure\Sulu\Metadata\FailedMessagesList;
use Yiggle\Hive\Processing\Infrastructure\Sulu\Metadata\UnconfirmedSubmissionsList;
use Yiggle\Hive\Submission\Application\Admin\PlacesFormListColumn;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Metadata\SubmissionsList;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Settings\FollowUpSection;
use Yiggle\Hive\Tax\Infrastructure\Sulu\Settings\CustomerTaxSection;
use Yiggle\Hive\Tests\Fixtures\Extension\CostCenterSection;
use Yiggle\Hive\YiggleHiveBundle;

/**
 * In a Sulu host every bundle section, list and form and a host's own section are tagged without
 * configuration, and the Commerce ones only exist with Commerce.
 */
final class SettingsSectionsRegistrationTest extends TestCase
{
    private const array CORE = [
        FormGeneralSection::class, FormRegisteringSection::class, FormAfterSendingSection::class,
        FormPrivacySection::class, FormAdvancedSection::class, WebhooksSection::class, MailSenderSection::class,
        MailBrandingSection::class, AdminMailSection::class, CustomerMailSection::class, CancellationMailSection::class,
        FollowUpSection::class,
    ];

    private const array COMMERCE = [
        PaymentSection::class, PaymentTextsSection::class, DiscountCodesSection::class, PaymentMailsSection::class,
        CustomerTaxSection::class,
    ];

    /**
     * Rarely changed sections the admin collapses: each says how it stands.
     */
    private const array COLLAPSED = [
        FormAfterSendingSection::class, FormPrivacySection::class, FormAdvancedSection::class, WebhooksSection::class,
        MailSenderSection::class, MailBrandingSection::class, CancellationMailSection::class, PaymentTextsSection::class, DiscountCodesSection::class,
        PaymentMailsSection::class, CustomerTaxSection::class, InvoiceSection::class,
    ];

    private const array CORE_LISTS = [
        FormsList::class, SubmissionsList::class, UnconfirmedSubmissionsList::class, FailedMessagesList::class,
    ];

    private const array CORE_FORMS = [FormAddForm::class, FormStepsForm::class];

    /**
     * @return iterable<string, array{bool}>
     */
    public static function commerceStates(): iterable
    {
        yield 'commerce enabled' => [true];
        yield 'commerce disabled' => [false];
    }

    #[DataProvider('commerceStates')]
    public function testBundleSectionsAreTaggedAndCommerceOnlyWithCommerce(bool $commerce): void
    {
        $builder = $this->hostContainer($commerce);

        $expected = $commerce ? [...self::CORE, ...self::COMMERCE] : self::CORE;
        $tagged = array_keys($builder->findTaggedServiceIds(FormSettingsSectionInterface::TAG));
        sort($expected);
        sort($tagged);

        self::assertSame($expected, $tagged);
        self::assertTrue($builder->getDefinition(SettingsFormMetadataLoader::class)->hasTag('sulu_admin.form_metadata_loader'));
    }

    public function testTheInvoiceSectionComesWithTheInvoiceSwitch(): void
    {
        $sections = static fn (ContainerBuilder $builder): array => array_keys($builder->findTaggedServiceIds(FormSettingsSectionInterface::TAG));

        self::assertNotContains(InvoiceSection::class, $sections($this->hostContainer(true)));
        self::assertContains(InvoiceSection::class, $sections($this->hostContainer(true, invoices: true)));
    }

    #[DataProvider('commerceStates')]
    public function testBundleListsAndFormsAreTaggedAndCommerceOnlyWithCommerce(bool $commerce): void
    {
        $builder = $this->hostContainer($commerce);

        self::assertSame(
            self::sorted($commerce ? [...self::CORE_LISTS, DiscountSeriesCodesList::class, DiscountsList::class] : self::CORE_LISTS),
            self::sorted(array_keys($builder->findTaggedServiceIds(AdminListInterface::TAG))),
        );
        self::assertSame(
            self::sorted($commerce ? [...self::CORE_FORMS, DiscountCodeForm::class, DiscountCodeSeriesAddForm::class, DiscountCodeSeriesForm::class, DiscountSeriesCodeForm::class, ShopSettingsForm::class] : self::CORE_FORMS),
            self::sorted(array_keys($builder->findTaggedServiceIds(AdminFormInterface::TAG))),
        );
        self::assertTrue($builder->getDefinition(AdminLists::class)->hasTag('sulu_admin.list_metadata_loader'));
        self::assertTrue($builder->getDefinition(AdminFormMetadataLoader::class)->hasTag('sulu_admin.form_metadata_loader'));
    }

    /**
     * Without the tag the forms list shows the raw `published` flag, which the admin renders as an empty cell.
     */
    public function testTheFormsListColumnsAreTagged(): void
    {
        self::assertSame(
            self::sorted([FormStatusListColumn::class, PlacesFormListColumn::class]),
            self::sorted(array_keys($this->hostContainer(false)->findTaggedServiceIds(FormListColumnInterface::TAG))),
        );
    }

    public function testEveryCollapsedBundleSectionHasASummary(): void
    {
        $builder = $this->hostContainer(true);
        foreach (self::COLLAPSED as $section) {
            $class = $builder->getDefinition($section)->getClass();
            self::assertNotNull($class, $section);
            self::assertTrue(is_a($class, FormSettingsSummaryInterface::class, true), $section);
        }
    }

    public function testAHostSectionIsTaggedByAutoconfiguration(): void
    {
        $builder = $this->hostContainer(false, static function (ContainerBuilder $builder): void {
            $builder->register(CostCenterSection::class, CostCenterSection::class)->setAutoconfigured(true);
        });

        self::assertTrue($builder->getDefinition(CostCenterSection::class)->hasTag(FormSettingsSectionInterface::TAG));
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private static function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }

    /**
     * @param (\Closure(ContainerBuilder): void)|null $host
     */
    private function hostContainer(bool $commerce, ?\Closure $host = null, bool $invoices = false): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.debug', false);
        $builder->setParameter('kernel.environment', 'prod');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', \dirname(__DIR__, 5));
        $builder->setParameter('kernel.bundles', [
            'SuluAdminBundle' => SuluAdminBundle::class,
        ]);
        $builder->setParameter('kernel.bundles_metadata', []);

        $extension = new YiggleHiveBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([[
            'enable_sulu' => true,
            'commerce' => [
                'enabled' => $commerce,
                'invoices' => [
                    'enabled' => $invoices,
                ],
            ],
        ]], $builder);
        if ($host !== null) {
            $host($builder);
        }

        new ResolveClassPass()->process($builder);
        new RegisterAutoconfigureAttributesPass()->process($builder);
        new ResolveInstanceofConditionalsPass()->process($builder);

        return $builder;
    }
}
