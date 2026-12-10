<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\FieldType;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\Hive\Form\Domain\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;

final class WizardFieldTypeRegistryTest extends TestCase
{
    public function testADisplayOnlyTypeTakesNoAnswers(): void
    {
        $notice = $this->createStubForIntersectionOfInterfaces([WizardFieldTypeHandlerInterface::class, DisplayOnlyFieldTypeInterface::class]);
        $text = $this->createStub(WizardFieldTypeHandlerInterface::class);
        $registry = new WizardFieldTypeRegistry(new ServiceLocator([
            'host_notice' => static fn (): object => $notice,
            'text' => static fn (): object => $text,
        ]));

        self::assertFalse($registry->takesAnswers('host_notice'));
        self::assertTrue($registry->takesAnswers('text'));
        self::assertTrue($registry->takesAnswers('removed_type'), 'An answer of a type that is gone stays in the data.');
    }
}
