<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Symfony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\RegisterAutoconfigureAttributesPass;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\DiscountCodesSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentMailsSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Settings\PaymentTextsSection;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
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
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\CostCenterSection;
use Yiggle\FormWizardBundle\Webhook\Infrastructure\Sulu\Settings\WebhooksSection;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

/**
 * ADR 016: in a Sulu host every bundle section and a host's own section are tagged without configuration, and the
 * Commerce sections only exist with Commerce.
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
    ];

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

    public function testAHostSectionIsTaggedByAutoconfiguration(): void
    {
        $builder = $this->hostContainer(false, static function (ContainerBuilder $builder): void {
            $builder->register(CostCenterSection::class, CostCenterSection::class)->setAutoconfigured(true);
        });

        self::assertTrue($builder->getDefinition(CostCenterSection::class)->hasTag(FormSettingsSectionInterface::TAG));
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
        $builder->setParameter('kernel.bundles', []);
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

        new RegisterAutoconfigureAttributesPass()->process($builder);
        new ResolveInstanceofConditionalsPass()->process($builder);

        return $builder;
    }
}
