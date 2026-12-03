<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\SuluAdminBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

/**
 * The admin layer loads when the host runs Sulu, unless the host says otherwise (FW-814).
 */
final class SuluDetectionTest extends TestCase
{
    #[DataProvider('cases')]
    public function testEnableSuluResolvesFromTheRegisteredBundles(bool $suluRegistered, ?bool $configured, bool $expected): void
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.debug', false);
        $builder->setParameter('kernel.environment', 'prod');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.project_dir', \dirname(__DIR__, 3));
        $builder->setParameter('kernel.bundles', $suluRegistered ? [
            'SuluAdminBundle' => SuluAdminBundle::class,
        ] : []);
        $builder->setParameter('kernel.bundles_metadata', []);

        $extension = new YiggleFormWizardBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$configured === null ? [] : [
            'enable_sulu' => $configured,
        ]], $builder);

        /** @var array{enable_sulu: bool} $config */
        $config = $builder->getParameter('yiggle_form_wizard.config');
        self::assertSame($expected, $config['enable_sulu']);
    }

    /**
     * @return iterable<string, array{bool, ?bool, bool}>
     */
    public static function cases(): iterable
    {
        yield 'Sulu host' => [true, null, true];
        yield 'plain Symfony host' => [false, null, false];
        yield 'Sulu host that opts out' => [true, false, false];
        yield 'Sulu host that opts in' => [true, true, true];
    }
}
