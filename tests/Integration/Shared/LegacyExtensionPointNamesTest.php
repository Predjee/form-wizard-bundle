<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Shared;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Yiggle\Hive\Form\Domain\FieldType\AbstractFieldTypeHandler;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Payment\Application\AsPaymentProvider;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Tests\Fixtures\Extension\Legacy\LegacyNamedFieldTypeHandler;
use Yiggle\Hive\Tests\Fixtures\Extension\Legacy\LegacyNamedPaymentProvider;
use Yiggle\Hive\Tests\Kernel\LegacyNamesTestKernel;

/**
 * The 0.5 names of the extension points stay usable until 1.0.
 */
final class LegacyExtensionPointNamesTest extends KernelTestCase
{
    public function testOldNamesAreAliasesOfTheMovedTypes(): void
    {
        self::assertSame(AsFieldType::class, new \ReflectionClass('Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType')->getName());
        self::assertSame(AsPaymentProvider::class, new \ReflectionClass('Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\AsPaymentProvider')->getName());
        self::assertSame(AbstractFieldTypeHandler::class, new \ReflectionClass('Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler')->getName());
    }

    public function testExtensionsUsingTheOldAttributeNamesAreRegistered(): void
    {
        $container = self::getContainer();

        $fieldTypes = $container->get(FieldTypeRegistryInterface::class);
        self::assertInstanceOf(FieldTypeRegistryInterface::class, $fieldTypes);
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
