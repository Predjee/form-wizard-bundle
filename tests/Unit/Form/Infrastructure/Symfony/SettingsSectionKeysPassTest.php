<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Symfony;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\DecoratorServicePass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormGeneralSection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\FormPrivacySection;
use Yiggle\FormWizardBundle\Form\Infrastructure\Symfony\DependencyInjection\Compiler\SettingsSectionKeysPass;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\CostCenterSection;
use Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Settings\StubSection;

final class SettingsSectionKeysPassTest extends TestCase
{
    public function testDistinctSectionsPass(): void
    {
        $this->process($this->container(FormGeneralSection::class, FormPrivacySection::class, CostCenterSection::class));

        $this->addToAssertionCount(1);
    }

    public function testTwoSectionsWithTheSameKeyFailNamingBoth(): void
    {
        $container = $this->container(FormPrivacySection::class);
        $container->register('app.privacy', FormPrivacySection::class)->addTag(FormSettingsSectionInterface::TAG);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Settings sections "' . FormPrivacySection::class . '" and "app.privacy" both use the key "form.privacy".');
        $this->process($container);
    }

    public function testTwoSectionsClaimingOnePayloadKeyFail(): void
    {
        $container = $this->container(FormGeneralSection::class, StubSection::class);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('both claim the payload key "title"');
        $this->process($container);
    }

    public function testATaggedServiceMustBeASection(): void
    {
        $container = new ContainerBuilder();
        $container->register('app.not_a_section', \stdClass::class)->addTag(FormSettingsSectionInterface::TAG);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('does not implement');
        $this->process($container);
    }

    public function testADecoratorReplacesTheSectionItDecorates(): void
    {
        $container = $this->container(FormPrivacySection::class);
        $container->register('app.privacy', FormPrivacySection::class)
            ->setDecoratedService(FormPrivacySection::class)
            ->addTag(FormSettingsSectionInterface::TAG);

        new DecoratorServicePass()->process($container);
        $this->process($container);

        self::assertSame(['app.privacy'], array_keys($container->findTaggedServiceIds(FormSettingsSectionInterface::TAG)));
    }

    /**
     * @param class-string ...$classes
     */
    private function container(string ...$classes): ContainerBuilder
    {
        $container = new ContainerBuilder();
        foreach ($classes as $class) {
            $container->register($class, $class)->addTag(FormSettingsSectionInterface::TAG);
        }

        return $container;
    }

    private function process(ContainerBuilder $container): void
    {
        new SettingsSectionKeysPass()->process($container);
    }
}
