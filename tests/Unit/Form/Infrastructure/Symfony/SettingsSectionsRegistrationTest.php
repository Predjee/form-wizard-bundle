<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Symfony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\SuluAdminBundle;
use Symfony\Component\DependencyInjection\Compiler\RegisterAutoconfigureAttributesPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveClassPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata\DiscountCodeForm;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata\DiscountCodeSeriesAddForm;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata\DiscountCodeSeriesForm;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata\DiscountCodeSeriesList;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata\DiscountCodesList;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata\DiscountSeriesCodeForm;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata\DiscountSeriesCodesList;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Metadata\ShopSettingsForm;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\CustomerTaxSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\InvoiceSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormStatusListColumn;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSummaryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormListColumnInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\AdminFormMetadataLoader;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\AdminLists;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\FormAddForm;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\FormsList;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\FormStepsForm;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAdvancedSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormAfterSendingSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormGeneralSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormRegisteringSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SettingsFormMetadataLoader;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\AdminMailSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\CustomerMailSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\MailBrandingSection;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Sulu\Settings\MailSenderSection;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Metadata\FailedMessagesList;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Metadata\UnconfirmedSubmissionsList;
use Yiggle\FormWizardBundle\Submission\Application\Admin\PlacesFormListColumn;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Metadata\SubmissionsList;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\CostCenterSection;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings\WebhooksSection;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

/**
 * ADR 016: in a Sulu host every bundle section, list and form and a host's own section are tagged without
 * configuration, and the Commerce ones only exist with Commerce.
 */
final class SettingsSectionsRegistrationTest extends TestCase
{
    private const array CORE = [
        FormGeneralSection::class, FormRegisteringSection::class, FormAfterSendingSection::class,
        FormPrivacySection::class, FormAdvancedSection::class, WebhooksSection::class, MailSenderSection::class,
        MailBrandingSection::class, AdminMailSection::class, CustomerMailSection::class,
    ];

    private const array COMMERCE = [
        PaymentSection::class, PaymentTextsSection::class, DiscountCodesSection::class, PaymentMailsSection::class,
        CustomerTaxSection::class, InvoiceSection::class,
    ];

    /**
     * Rarely changed sections the admin collapses (ADR 017): each says how it stands.
     */
    private const array COLLAPSED = [
        FormAfterSendingSection::class, FormPrivacySection::class, FormAdvancedSection::class, WebhooksSection::class,
        MailSenderSection::class, MailBrandingSection::class, PaymentTextsSection::class, DiscountCodesSection::class,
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

    #[DataProvider('commerceStates')]
    public function testBundleListsAndFormsAreTaggedAndCommerceOnlyWithCommerce(bool $commerce): void
    {
        $builder = $this->hostContainer($commerce);

        self::assertSame(
            self::sorted($commerce ? [...self::CORE_LISTS, DiscountCodesList::class, DiscountCodeSeriesList::class, DiscountSeriesCodesList::class] : self::CORE_LISTS),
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
     * FW-925: without the tag the forms list shows the raw `published` flag, which the admin renders as an empty cell.
     */
    public function testTheFormsListColumnsAreTagged(): void
    {
        self::assertSame(
            self::sorted([FormStatusListColumn::class, PlacesFormListColumn::class]),
            self::sorted(array_keys($this->hostContainer(false)->findTaggedServiceIds(WizardFormListColumnInterface::TAG))),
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
    private function hostContainer(bool $commerce, ?\Closure $host = null): ContainerBuilder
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

        $extension = new YiggleFormWizardBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([[
            'enable_sulu' => true,
            'commerce' => [
                'enabled' => $commerce,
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
