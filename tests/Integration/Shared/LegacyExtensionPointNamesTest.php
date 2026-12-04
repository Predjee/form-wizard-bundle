<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Shared;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\AsPaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Legacy\LegacyNamedFieldTypeHandler;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Legacy\LegacyNamedPaymentProvider;
use Yiggle\FormWizardBundle\Tests\Kernel\LegacyNamesTestKernel;

/**
 * The 0.5 names of the extension points stay usable until 2.0 (FW-960).
 */
final class LegacyExtensionPointNamesTest extends KernelTestCase
{
    public function testOldNamesAreAliasesOfTheMovedTypes(): void
    {
        self::assertSame(AsWizardFieldType::class, new \ReflectionClass('Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType')->getName());
        self::assertSame(AsPaymentProvider::class, new \ReflectionClass('Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\AsPaymentProvider')->getName());
        self::assertSame(AbstractWizardFieldTypeHandler::class, new \ReflectionClass('Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler')->getName());
    }

    public function testExtensionsUsingTheOldAttributeNamesAreRegistered(): void
    {
        $container = self::getContainer();

        $fieldTypes = $container->get(WizardFieldTypeRegistryInterface::class);
        self::assertInstanceOf(WizardFieldTypeRegistryInterface::class, $fieldTypes);
        self::assertInstanceOf(LegacyNamedFieldTypeHandler::class, $fieldTypes->get(LegacyNamedFieldTypeHandler::KEY));

        $providers = $container->get(PaymentProviderRegistryInterface::class);
        self::assertInstanceOf(PaymentProviderRegistryInterface::class, $providers);
        self::assertInstanceOf(LegacyNamedPaymentProvider::class, $providers->get(LegacyNamedPaymentProvider::ALIAS));
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return LegacyNamesTestKernel::class;
    }
}
