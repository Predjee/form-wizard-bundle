<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity\ExtendedWizardForm;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

/**
 * A host registers SuluAdminBundle before this bundle, so sulu_admin resolves the configuration prepended here
 * before this bundle's extension loads.
 */
final class PrependedModelParametersTest extends TestCase
{
    public function testSuluAdminResolvesTheDefaultFormModel(): void
    {
        self::assertSame(WizardForm::class, $this->resolvedSecurityClass([]));
    }

    public function testSuluAdminResolvesAHostFormModel(): void
    {
        self::assertSame(ExtendedWizardForm::class, $this->resolvedSecurityClass([[
            'objects' => [
                'form' => [
                    'model' => ExtendedWizardForm::class,
                ],
            ],
        ]]));
    }

    /**
     * @param list<array<string, mixed>> $hostConfigs
     */
    private function resolvedSecurityClass(array $hostConfigs): mixed
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.debug', false);
        $builder->setParameter('kernel.environment', 'prod');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', \dirname(__DIR__, 3));
        $builder->registerExtension(new class() extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'sulu_admin';
            }
        });
        $extension = new YiggleFormWizardBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $builder->registerExtension($extension);
        foreach ($hostConfigs as $hostConfig) {
            $builder->loadFromExtension('yiggle_form_wizard', $hostConfig);
        }

        $extension->prepend($builder);

        /** @var list<array<string, mixed>> $configs */
        $configs = $builder->getParameterBag()->resolveValue($builder->getExtensionConfig('sulu_admin'));
        foreach ($configs as $config) {
            if (isset($config['resources'][FormAdminKeys::RESOURCE_KEY]['security_class'])) {
                return $config['resources'][FormAdminKeys::RESOURCE_KEY]['security_class'];
            }
        }

        return null;
    }
}
